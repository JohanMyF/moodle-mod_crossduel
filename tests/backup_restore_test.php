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
 * Backup and restore checks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\attempt_manager;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\presence_manager;
use mod_crossduel\local\puzzle_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');
require_once($CFG->dirroot . '/mod/crossduel/locallib.php');

/**
 * Compare a restored crossword with the source in a separate course.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Seed real activity records and duplicate the course through Moodle.
     *
     * @param bool $users Include learner records.
     * @param int $hints Hint policy to exercise.
     * @param float $penalty Fraction deducted per wrong answer.
     * @param int $replay Enable a second attempt.
     * @return \stdClass Source and copy details.
     */
    private function duplicate(bool $users, int $hints = 1, float $penalty = 0, int $replay = 0): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/externallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $module = $generator->create_module('crossduel', [
            'course' => $course->id,
            'name' => 'Time Capsule',
            'wordlist' => "CAT|Pet\n\nCAR|Vehicle",
            'invitescope' => 2,
            'allowreplay' => $replay,
            'useaverage' => $replay,
            'wordpenalty' => $penalty,
            'sharedpenalty' => 1,
            'grade' => 80,
            'passpercentage' => 75,
            'revealpercent' => 30,
        ]);
        $source = $DB->get_record('crossduel', ['id' => $module->id], '*', MUST_EXIST);
        $source->intelligenthints = $hints;
        $entries = crossduel_preview_parse_wordlist($source->wordlist);
        crossduel_preview_save_approved_layout($source, crossduel_generate_draft_layout($entries));
        $rows = array_values(puzzle_manager::get_approved_layout_rows($source->id));
        $this->assertCount(2, $rows);
        $a = $generator->create_user()->id;
        $b = $generator->create_user()->id;
        $solo = $generator->create_user()->id;
        foreach ([$a, $b, $solo] as $id) {
            $generator->enrol_user($id, $course->id, 'student');
        }
        $attempt = attempt_manager::get_or_create_attempt($source->id, $solo);
        attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'DOG', false);
        attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'CAT', true);
        if ($replay) {
            \mod_crossduel\local\replay_manager::submit($source, $attempt, $rows, $rows[1]->wordid, 'CAR', true);
            $this->assertTrue(\mod_crossduel\local\replay_manager::restart($source, $solo, $attempt->id, 0));
        }
        crossduel_update_user_grade($source, $solo);
        presence_manager::touch_presence($source->id, $solo);
        multiplayer_manager::create_invitation($source, $a, $b);
        $game = multiplayer_manager::get_user_current_game($source->id, $a);
        multiplayer_manager::accept_invitation($game);
        multiplayer_manager::store_move($game, $rows, $a, $rows[0], 'CAT', true);
        $this->assertEquals($b, $game->currentturn);
        $result = \core_course_external::duplicate_course(
            $course->id,
            'Restored crossword',
            'copy' . $course->id,
            $course->category,
            1,
            [
                ['name' => 'activities', 'value' => 1],
                ['name' => 'users', 'value' => (int)$users],
            ]
        );
        $copy = $DB->get_record('crossduel', ['course' => $result['id']], '*', MUST_EXIST);
        $this->assertEquals(2, $copy->invitescope);
        $this->assertNotEquals($source->id, $copy->id);
        $this->assertEquals(1, $DB->count_records('crossduel_move', ['gameid' => $game->id]));
        $this->assertEquals(40 * (1 - $penalty + $replay), crossduel_get_user_grade_record($source, $solo)->rawgrade);
        $this->assertFalse($DB->record_exists('crossduel_presence', ['crossduelid' => $copy->id]));
        $slots = array_values(puzzle_manager::get_approved_layout_rows($copy->id));
        $this->assertCount(2, $slots);
        return (object)compact('source', 'copy', 'rows', 'slots', 'a', 'b', 'solo', 'game', 'attempt');
    }

    /**
     * Restore the saved and current attempts without duplicating credit.
     */
    public function test_restored_replay(): void {
        global $DB;
        $data = $this->duplicate(true, 1, 0.25, 1);
        $this->assertEquals(1, $data->copy->useaverage);
        $this->assertEquals(1, $data->copy->allowreplay);
        $key = ['crossduelid' => $data->copy->id, 'userid' => $data->solo];
        $this->assertEquals(2, $DB->count_records('crossduel_attempt', $key));
        $this->assertEquals(70, crossduel_get_user_grade_record($data->copy, $data->solo)->rawgrade);
    }

    /**
     * Check a nonzero penalty survives restoration with learner data.
     */
    public function test_restored_penalty(): void {
        $data = $this->duplicate(true, 1, 0.25);
        $this->assertEquals(0.25, $data->copy->wordpenalty);
        $this->assertEquals(1, $data->copy->sharedpenalty);
        $this->assertEquals(30, crossduel_get_user_grade_record($data->copy, $data->solo)->rawgrade);
    }

    /**
     * Teacher settings and word relationships must survive an empty classroom copy.
     */
    public function test_content_only(): void {
        global $DB;
        $data = $this->duplicate(false);
        $fields = ['wordlist', 'grade', 'wordpenalty', 'sharedpenalty', 'passpercentage', 'revealpercent'];
        foreach (array_merge($fields, ['intelligenthints', 'layoutapproved']) as $field) {
            $this->assertEquals($data->source->$field, $data->copy->$field, $field);
        }
        foreach ($data->slots as $i => $slot) {
            $this->assertNotEquals($data->rows[$i]->wordid, $slot->wordid);
            $this->assertTrue($DB->record_exists('crossduel_word', ['id' => $slot->wordid, 'crossduelid' => $data->copy->id]));
            foreach (['normalizedword', 'cluetext', 'direction', 'startrow', 'startcol', 'cluenumber'] as $field) {
                $this->assertEquals($data->rows[$i]->$field, $slot->$field);
            }
        }
        foreach (['crossduel_attempt', 'crossduel_game'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['crossduelid' => $data->copy->id]));
        }
        $this->assertEquals(1, $DB->count_records('crossduel_move'));
        $this->assertEquals(1, $DB->count_records('crossduel_attempt_word'));
    }

    /**
     * A current backup of a legacy activity keeps the original hint setting.
     */
    public function test_legacy_setting(): void {
        $data = $this->duplicate(false, 0);
        $this->assertEquals(0, $data->copy->intelligenthints);
    }

    /**
     * With users included, solo progress must still produce the same mark.
     */
    public function test_solo_history(): void {
        global $DB;
        $data = $this->duplicate(true);
        $attempt = $DB->get_record('crossduel_attempt', ['crossduelid' => $data->copy->id, 'userid' => $data->solo]);
        $this->assertNotFalse($attempt, 'No solo attempt was restored with users enabled.');
        $this->assertNotEquals($data->attempt->id, $attempt->id);
        $word = $DB->get_record('crossduel_attempt_word', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertEquals($data->slots[0]->wordid, $word->wordid);
        $this->assertEquals(1, $word->wrongcount);
        $this->assertSame('CAT', $word->useranswer);
        $this->assertEquals(40, crossduel_get_user_grade_record($data->copy, $data->solo)->rawgrade);
    }

    /**
     * Both players must be able to resume the same shared board at B's turn.
     */
    public function test_shared_history(): void {
        global $DB;
        $data = $this->duplicate(true);
        $game = multiplayer_manager::get_user_current_game($data->copy->id, $data->b);
        $this->assertNotNull($game, 'No multiplayer game was restored with users enabled.');
        $this->assertNotEquals($data->game->id, $game->id);
        $this->assertSame('active', $game->status);
        $this->assertEquals($data->a, $game->playera);
        $this->assertEquals($data->b, $game->playerb);
        $this->assertEquals($data->b, $game->currentturn);
        $this->assertSame([(int)$data->slots[0]->wordid => true], multiplayer_manager::get_solved_word_ids($game));
        $move = $DB->get_record('crossduel_move', ['gameid' => $game->id], '*', MUST_EXIST);
        $this->assertEquals($data->a, $move->userid);
        $this->assertEquals($data->slots[0]->wordid, $move->wordid);
        $this->assertSame('CAT', $move->submittedanswer);
    }

    /**
     * Finish only the restored game and reconstruct both awards independently of the original.
     */
    public function test_finish_restored_game(): void {
        global $DB;
        $data = $this->duplicate(true);
        $game = multiplayer_manager::get_user_current_game($data->copy->id, $data->b);
        $this->assertNotNull($game);
        $this->assertEquals($data->b, $game->currentturn);
        $this->assertEquals($data->b, $game->verticalplayer);
        $target = $data->slots[1];
        $this->assertSame('CAR', $target->normalizedword);
        multiplayer_manager::store_move($game, $data->slots, $data->b, $target, 'CAR', true);
        multiplayer_manager::finalize_if_complete($game, $data->slots);
        $this->assertSame('completed', $game->status);
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $game->id]));
        foreach ([$data->a, $data->b] as $player) {
            $this->assertEquals(80, crossduel_get_user_grade_record($data->copy, $player)->rawgrade);
            $this->assertEquals(0, crossduel_get_user_grade_record($data->source, $player)->rawgrade);
        }
        $this->assertEquals(1, $DB->count_records('crossduel_move', ['gameid' => $data->game->id]));
        $this->assertSame('active', $DB->get_field('crossduel_game', 'status', ['id' => $data->game->id]));
    }
}
