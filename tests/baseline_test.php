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
 * Gameplay and grade reconstruction checks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\answer_manager;
use mod_crossduel\local\attempt_manager;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\puzzle_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');

/**
 * Two intersecting words and two synthetic learners.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class baseline_test extends \advanced_testcase {
    /**
     * Invalid lines must not alter the order of playable words.
     */
    public function test_authoring(): void {
        $words = crossduel_parse_wordlist(" Cat |Pet\r\n\nBad\n|Missing\nA|B|C\nCar|Vehicle");
        $this->assertSame(['CAT', 'CAR'], array_column($words, 'normalizedword'));
        $this->assertSame([1, 2], array_column($words, 'sortorder'));
    }

    /**
     * Answer checking should tolerate case and whitespace.
     */
    public function test_answers(): void {
        $row = (object)['normalizedword' => 'CAT', 'wordid' => 7];
        $this->assertTrue(answer_manager::is_correct(' cat ', $row));
        $this->assertFalse(answer_manager::is_correct('car', $row));
        $this->assertNull(answer_manager::find_target_row([$row], 8));
    }

    /**
     * Create an isolated graded activity.
     *
     * @return array Activity, players and slots.
     */
    private function puzzle(): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $a = (int)$generator->create_user()->id;
        $b = (int)$generator->create_user()->id;
        foreach ([$a, $b] as $userid) {
            $generator->enrol_user($userid, $course->id, 'student');
        }
        $activity = (object)[
            'course' => $course->id,
            'name' => 'Shared crossword',
            'grade' => 80,
            'wordlist' => "Cat|Pet\nCar|Vehicle",
        ];
        $module = $generator->create_module('crossduel', $activity);
        $id = (int)$module->id;
        $words = $DB->get_records('crossduel_word', ['crossduelid' => $id], 'sortorder');
        foreach ($words as $word) {
            $DB->insert_record('crossduel_layoutslot', (object)[
                'crossduelid' => $id,
                'wordid' => $word->id,
                'direction' => $word->normalizedword === 'CAT' ? 'H' : 'V',
                'placementorder' => $word->sortorder,
                'cluenumber' => 1,
                'startrow' => 1,
                'startcol' => 1,
            ]);
        }
        $DB->set_field('crossduel', 'layoutapproved', 1, ['id' => $id]);
        $rows = array_values(puzzle_manager::get_approved_layout_rows($id));
        $this->assertCount(2, $rows);
        return [$DB->get_record('crossduel', ['id' => $id], '*', MUST_EXIST), $a, $b, $rows];
    }

    /**
     * A second submission must not earn duplicate solo credit.
     */
    public function test_solo(): void {
        [$activity, $a, $b, $rows] = $this->puzzle();
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $a);
        for ($i = 0; $i < 2; $i++) {
            attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'CAT', true);
        }
        $this->assertEquals(40, crossduel_get_user_grade_record($activity, $a)->rawgrade);
        $this->assertEquals(0, crossduel_get_user_grade_record($activity, $b)->rawgrade);
    }

    /**
     * Read actual Gradebook raw credit without converting a missing row to zero.
     *
     * @param \stdClass $activity Activity.
     * @param int $userid Player.
     * @return float
     */
    private function credit(\stdClass $activity, int $userid): float {
        global $DB;
        $item = $DB->get_record('grade_items', [
            'courseid' => $activity->course,
            'itemtype' => 'mod',
            'itemmodule' => 'crossduel',
            'iteminstance' => $activity->id,
            'itemnumber' => 0,
        ], '*', MUST_EXIST);
        $grade = $DB->get_record('grade_grades', ['itemid' => $item->id, 'userid' => $userid], '*', MUST_EXIST);
        $this->assertNotNull($grade->rawgrade);
        return (float)$grade->rawgrade;
    }

    /**
     * Play through both moves and check the initial awards.
     *
     * @return array Activity, users and layout.
     */
    private function finish(): array {
        global $DB;
        [$activity, $a, $b, $rows] = $this->puzzle();
        multiplayer_manager::create_invitation($activity, $a, $b);
        $game = $DB->get_record('crossduel_game', ['crossduelid' => $activity->id], '*', MUST_EXIST);
        $this->assertSame('invited', $game->status);
        multiplayer_manager::accept_invitation($game);
        foreach ([$a, $b] as $i => $user) {
            $row = $rows[$i];
            $this->assertEquals($user, $game->currentturn);
            $this->assertTrue(multiplayer_manager::word_allowed($row, multiplayer_manager::get_user_direction($game, $user)));
            $answer = $row->normalizedword;
            $correct = answer_manager::is_correct($answer, $row);
            multiplayer_manager::store_move($game, $rows, $user, $row, $answer, $correct);
            $game = $DB->get_record('crossduel_game', ['id' => $game->id], '*', MUST_EXIST);
            multiplayer_manager::finalize_if_complete($game, $rows);
            $this->assertSame($i === 0 ? 'active' : 'completed', $game->status);
        }
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $game->id]));
        $this->assertEquals(80, $this->credit($activity, $a));
        $this->assertEquals(80, $this->credit($activity, $b));
        return [$activity, $a, $b, $rows];
    }

    /**
     * A shared finish awards both learners full credit.
     */
    public function test_pair_completion(): void {
        $this->finish();
    }

    /**
     * Rebuilding one learner's grade should retain the shared award.
     */
    public function test_individual_regrade(): void {
        [$activity, , $b] = $this->finish();
        crossduel_update_grades($activity, $b);
        $this->assertEquals(80, $this->credit($activity, $b), 'Player B after individual recalculation');
    }

    /**
     * Partial solo progress must not erase a completed shared award.
     */
    public function test_bulk_regrade(): void {
        [$activity, $a, $b, $rows] = $this->finish();
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $a);
        attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'CAT', true);
        crossduel_update_grades($activity);
        $this->assertEquals(80, $this->credit($activity, $a), 'Player A after bulk recalculation');
        $this->assertEquals(80, $this->credit($activity, $b));
    }

    /**
     * Clear raw grades in the test database to expose missing multiplayer-only records.
     */
    public function test_rebuild_without_solo_attempts(): void {
        global $DB;
        [$activity, $a, $b] = $this->finish();
        $itemid = $DB->get_field('grade_items', 'id', [
            'itemtype' => 'mod',
            'itemmodule' => 'crossduel',
            'iteminstance' => $activity->id,
        ], MUST_EXIST);
        $DB->set_field('grade_grades', 'rawgrade', 0, ['itemid' => $itemid]);
        crossduel_update_grades($activity);
        $this->assertEquals(80, $this->credit($activity, $a));
        $this->assertEquals(80, $this->credit($activity, $b));
    }

    /**
     * Invited and active games confer no credit.
     */
    public function test_unfinished_game(): void {
        global $DB;
        [$activity, $a, $b] = $this->puzzle();
        multiplayer_manager::create_invitation($activity, $a, $b);
        $this->assertEquals(0, crossduel_get_user_grade_record($activity, $a)->rawgrade);
        $game = $DB->get_record('crossduel_game', ['crossduelid' => $activity->id], '*', MUST_EXIST);
        multiplayer_manager::accept_invitation($game);
        $this->assertEquals(0, crossduel_get_user_grade_record($activity, $b)->rawgrade);
    }

    /**
     * Alternate while both directions are open and keep play moving when only one remains.
     */
    public function test_turn_choices(): void {
        $rows = [(object)['wordid' => 1, 'direction' => 'H'], (object)['wordid' => 2, 'direction' => 'V']];
        foreach ([[11, 22], [22, 11]] as [$across, $down]) {
            $game = (object)['playera' => 11, 'playerb' => 22, 'horizontalplayer' => $across, 'verticalplayer' => $down];
            foreach ([11, 22] as $current) {
                $game->currentturn = $current;
                $other = $current === 11 ? 22 : 11;
                $this->assertSame($other, multiplayer_manager::get_next_turn($game, $rows, [], $current));
                $this->assertSame($across, multiplayer_manager::get_next_turn($game, $rows, [2 => true], $current));
                $this->assertSame($down, multiplayer_manager::get_next_turn($game, $rows, [1 => true], $current));
            }
        }
    }

    /**
     * Check direction assignments and exclude a nonparticipant from both directions.
     */
    public function test_direction_assignments(): void {
        $game = (object)['horizontalplayer' => 11, 'verticalplayer' => 22];
        foreach ([11 => 'H', 22 => 'V', 33 => ''] as $id => $expected) {
            $direction = multiplayer_manager::get_user_direction($game, $id);
            $this->assertSame($expected, $direction);
            foreach (['H', 'V'] as $axis) {
                $allowed = multiplayer_manager::word_allowed((object)['direction' => $axis], $direction);
                $this->assertSame($expected === $axis, $allowed);
            }
        }
    }

    /**
     * Declining an invitation releases both players for a new invitation.
     */
    public function test_decline_and_reinvite(): void {
        global $DB;
        [$activity, $a, $b] = $this->puzzle();
        multiplayer_manager::create_invitation($activity, $a, $b);
        $pending = multiplayer_manager::get_incoming_invites($activity->id, $b);
        $this->assertCount(1, $pending);
        $this->assertEmpty(multiplayer_manager::get_incoming_invites($activity->id, $a));
        $game = reset($pending);
        multiplayer_manager::decline_invitation($game);
        $this->assertSame('declined', $DB->get_field('crossduel_game', 'status', ['id' => $game->id]));
        $this->assertEmpty(multiplayer_manager::get_incoming_invites($activity->id, $b));
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $a));
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $b));
        multiplayer_manager::create_invitation($activity, $b, $a);
        $this->assertCount(1, multiplayer_manager::get_incoming_invites($activity->id, $a));
        $this->assertEquals(2, $DB->count_records('crossduel_game', ['crossduelid' => $activity->id]));
    }

    /**
     * Reload after each move. B finishes down first and A must be able to retry across.
     */
    public function test_player_a_finishes_after_retry(): void {
        global $DB;
        [$activity, $a, $b, $rows] = $this->puzzle();
        multiplayer_manager::create_invitation($activity, $a, $b);
        $game = multiplayer_manager::get_user_current_game($activity->id, $b);
        multiplayer_manager::accept_invitation($game);
        $moves = [
            [$a, 0, 'DOG', false, 0, $b],
            [$b, 1, 'CAR', true, 1, $a],
            [$a, 0, 'COT', false, 1, $a],
            [$a, 0, 'CAT', true, 2, null],
        ];
        foreach ($moves as [$player, $index, $answer, $expected, $count, $next]) {
            $game = multiplayer_manager::get_user_current_game($activity->id, $player);
            $this->assertEquals($player, $game->currentturn);
            $row = $rows[$index];
            $correct = answer_manager::is_correct($answer, $row);
            $this->assertSame($expected, $correct);
            multiplayer_manager::store_move($game, $rows, $player, $row, $answer, $correct);
            $game = $DB->get_record('crossduel_game', ['id' => $game->id], '*', MUST_EXIST);
            $this->assertCount($count, multiplayer_manager::get_solved_word_ids($game));
            multiplayer_manager::finalize_if_complete($game, $rows);
            if ($next !== null) {
                $this->assertSame('active', $game->status);
                $this->assertEquals($next, $game->currentturn);
            }
        }
        $this->assertSame('completed', $DB->get_field('crossduel_game', 'status', ['id' => $game->id]));
        $this->assertEquals(4, $DB->count_records('crossduel_move', ['gameid' => $game->id]));
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $game->id, 'correct' => 1]));
        $this->assertEquals(80, $this->credit($activity, $a));
        $this->assertEquals(80, $this->credit($activity, $b));
    }
}
