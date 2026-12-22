<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Access and privacy checks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_crossduel\external\get_game_state;
use mod_crossduel\external\get_lobby_state;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\presence_manager;
use mod_crossduel\privacy\provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');
require_once($CFG->dirroot . '/mod/crossduel/locallib.php');

/**
 * Exercise permissions and privacy using two activities and three synthetic learners.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class sentinel_test extends \advanced_testcase {
    /**
     * Create two games, each with a different move from each player.
     *
     * @return \stdClass Test records and approved scope.
     */
    private function scenario(): \stdClass {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $data = new \stdClass();
        foreach (['first', 'partner', 'observer'] as $role) {
            $data->$role = $generator->create_user();
            $generator->enrol_user($data->$role->id, $course->id, 'student');
        }
        $a = $data->first->id;
        $b = $data->partner->id;
        foreach (['one', 'two'] as $name) {
            $module = $generator->create_module('crossduel', [
                'course' => $course->id,
                'name' => 'Privacy ' . $name,
                'grade' => 80,
                'wordlist' => "CAT|Pet\nCAR|Vehicle",
            ]);
            $activity = $DB->get_record('crossduel', ['id' => $module->id], '*', MUST_EXIST);
            $entries = crossduel_preview_parse_wordlist($activity->wordlist);
            crossduel_preview_save_approved_layout($activity, crossduel_generate_draft_layout($entries));
            $rows = array_values(\mod_crossduel\local\puzzle_manager::get_approved_layout_rows($activity->id));
            multiplayer_manager::create_invitation($activity, $a, $b);
            $game = multiplayer_manager::get_user_current_game($activity->id, $a);
            multiplayer_manager::accept_invitation($game);
            multiplayer_manager::store_move($game, $rows, $a, $rows[0], 'FIRST' . $name, false);
            multiplayer_manager::store_move($game, $rows, $b, $rows[1], 'PARTNER' . $name, false);
            presence_manager::touch_presence($activity->id, $a);
            $data->$name = (object)[
                'id' => $activity->id,
                'cmid' => $module->cmid,
                'context' => \context_module::instance($module->cmid),
                'gameid' => $game->id,
            ];
        }
        $data->scope = new approved_contextlist($data->first, 'mod_crossduel', [$data->one->context->id]);
        return $data;
    }

    /**
     * A player receives only the game for the selected activity.
     */
    public function test_player_scope(): void {
        $data = $this->scenario();
        $this->setUser($data->first);
        $this->assertNotEquals($data->one->gameid, $data->two->gameid);
        $this->assertEquals($data->one->gameid, get_game_state::execute($data->one->cmid)['gameid']);
        $this->assertEquals($data->one->gameid, get_lobby_state::execute($data->one->cmid)['latestgameid']);
    }

    /**
     * Enrolment alone must not expose another pair's game.
     */
    public function test_observer(): void {
        $data = $this->scenario();
        $this->setUser($data->observer);
        $this->assertEquals(0, get_game_state::execute($data->one->cmid)['hasgame']);
        $this->assertEquals(0, get_lobby_state::execute($data->one->cmid)['latestgameid']);
        $this->assertFalse(has_capability('mod/crossduel:addinstance', $data->one->context));
    }

    /**
     * Removing play permission must prevent access to both state services.
     */
    public function test_revoked_play(): void {
        global $DB;
        $data = $this->scenario();
        $role = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/crossduel:play', CAP_PROHIBIT, $role, $data->one->context->id, true);
        $this->setUser($data->first);
        $this->assertFalse(has_capability('mod/crossduel:play', $data->one->context));
        foreach ([get_game_state::class, get_lobby_state::class] as $service) {
            try {
                $service::execute($data->one->cmid);
                $this->fail('Expected play permission to be enforced by ' . $service);
            } catch (\required_capability_exception $exception) {
                $this->assertInstanceOf(\required_capability_exception::class, $exception);
            }
        }
    }

    /**
     * Only participants should appear in the list of data subjects.
     */
    public function test_data_subjects(): void {
        $data = $this->scenario();
        $users = new userlist($data->one->context, 'mod_crossduel');
        provider::get_users_in_context($users);
        $this->assertEqualsCanonicalizing([$data->first->id, $data->partner->id], $users->get_userids());
        $contexts = provider::get_contexts_for_userid($data->first->id);
        $this->assertEqualsCanonicalizing([$data->one->context->id, $data->two->context->id], $contexts->get_contextids());
    }

    /**
     * Export only this player's answers within the approved activity.
     */
    public function test_export_scope(): void {
        global $DB;
        $data = $this->scenario();
        // Cross the 200-game batch boundary and verify both ends of the history.
        $game = $DB->get_record('crossduel_game', ['id' => $data->one->gameid], '*', MUST_EXIST);
        $key = ['gameid' => $game->id, 'userid' => $data->first->id];
        $move = $DB->get_record('crossduel_move', $key, '*', MUST_EXIST);
        unset($game->id, $move->id);
        $game->status = 'abandoned';
        for ($i = 0; $i < 200; $i++) {
            $move->gameid = $DB->insert_record('crossduel_game', $game);
        }
        $move->submittedanswer = 'LASTBATCH';
        $DB->insert_record('crossduel_move', $move);
        provider::export_user_data($data->scope);
        $result = writer::with_context($data->one->context)->get_data([]);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('FIRSTone', $json);
        $this->assertStringContainsString('LASTBATCH', $json);
        $this->assertStringNotContainsString('PARTNERone', $json);
        $this->assertStringNotContainsString('FIRSTtwo', $json);
        $this->assertFalse(writer::with_context($data->two->context)->has_any_data());
        provider::delete_data_for_user($data->scope);
        $this->assertFalse($DB->record_exists('crossduel_move', ['gameid' => $move->gameid]));
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $data->two->gameid]));
    }

    /**
     * Single-user deletion must preserve the partner and the second activity.
     */
    public function test_individual_erasure(): void {
        global $DB;
        $data = $this->scenario();
        provider::delete_data_for_user($data->scope);
        $key = ['gameid' => $data->one->gameid];
        $this->assertFalse($DB->record_exists('crossduel_move', $key + ['userid' => $data->first->id]));
        $this->assertTrue($DB->record_exists('crossduel_move', $key + ['userid' => $data->partner->id]));
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $data->two->gameid]));
        $this->assertEquals(0, $DB->count_records('crossduel_presence', ['crossduelid' => $data->one->id]));
    }

    /**
     * A partner must be free to play when the current participant has been erased.
     */
    public function test_partner_released(): void {
        $data = $this->scenario();
        provider::delete_data_for_user($data->scope);
        $this->assertFalse(multiplayer_manager::user_is_busy($data->one->id, $data->partner->id));
        $this->assertTrue(multiplayer_manager::user_is_busy($data->two->id, $data->partner->id));
    }

    /**
     * Bulk deletion must remove both players' moves only within the approved activity.
     */
    public function test_bulk_erasure(): void {
        global $DB;
        $data = $this->scenario();
        $ids = [$data->first->id, $data->partner->id];
        provider::delete_data_for_users(new approved_userlist($data->one->context, 'mod_crossduel', $ids));
        $this->assertEquals(0, $DB->count_records('crossduel_move', ['gameid' => $data->one->gameid]));
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $data->two->gameid]));
        $this->assertEquals(0, $DB->count_records('crossduel_presence', ['crossduelid' => $data->one->id]));
    }

    /**
     * Removing only the second player in bulk preserves the first player's answer.
     */
    public function test_bulk_one_partner(): void {
        global $DB;
        $data = $this->scenario();
        $scope = new approved_userlist($data->one->context, 'mod_crossduel', [$data->partner->id]);
        provider::delete_data_for_users($scope);
        $game = $DB->get_record('crossduel_game', ['id' => $data->one->gameid], '*', MUST_EXIST);
        $this->assertEquals($data->first->id, $game->playera);
        $this->assertEquals(0, $game->playerb);
        $this->assertEquals(0, $game->verticalplayer);
        $this->assertEquals(0, $game->lastplayer);
        $this->assertEquals(0, $game->currentturn);
        $this->assertFalse(multiplayer_manager::user_is_busy($data->one->id, $data->first->id));
        $this->assertEquals('FIRSTone', $DB->get_field('crossduel_move', 'submittedanswer', ['gameid' => $game->id], MUST_EXIST));
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $data->two->gameid]));
        provider::delete_data_for_users($scope);
        $this->assertEquals(1, $DB->count_records('crossduel_move', ['gameid' => $game->id]));
    }

    /**
     * A pending invitation must stop blocking the surviving learner.
     */
    public function test_pending_erasure(): void {
        global $DB;
        $data = $this->scenario();
        $game = $DB->get_record('crossduel_game', ['id' => $data->one->gameid], '*', MUST_EXIST);
        $DB->set_field('crossduel_game', 'status', 'cancelled', ['id' => $game->id]);
        $activity = $DB->get_record('crossduel', ['id' => $data->one->id], '*', MUST_EXIST);
        multiplayer_manager::create_invitation($activity, $data->first->id, $data->partner->id);
        $this->assertCount(1, multiplayer_manager::get_incoming_invites($activity->id, $data->partner->id));
        provider::delete_data_for_user($data->scope);
        $this->assertEmpty(multiplayer_manager::get_incoming_invites($activity->id, $data->partner->id));
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $data->partner->id));
    }

    /**
     * A completed partnership still contributes to the remaining learner's recalculated grade.
     */
    public function test_erasure_preserves_award(): void {
        global $DB;
        $data = $this->scenario();
        $activity = $DB->get_record('crossduel', ['id' => $data->one->id], '*', MUST_EXIST);
        $rows = array_values(\mod_crossduel\local\puzzle_manager::get_approved_layout_rows($activity->id));
        $game = multiplayer_manager::get_user_current_game($activity->id, $data->first->id);
        multiplayer_manager::store_move($game, $rows, $data->first->id, $rows[0], 'CAT', true);
        multiplayer_manager::store_move($game, $rows, $data->partner->id, $rows[1], 'CAR', true);
        multiplayer_manager::finalize_if_complete($game, $rows);
        $this->assertSame('completed', $game->status);
        provider::delete_data_for_user($data->scope);
        $this->assertSame('completed', $DB->get_field('crossduel_game', 'status', ['id' => $game->id]));
        $this->assertEquals(80, crossduel_get_user_grade_record($activity, $data->partner->id)->rawgrade);
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $game->id]));
    }
}
