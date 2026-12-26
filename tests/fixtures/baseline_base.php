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
 * Shared fixtures for CrossDuel baseline tests.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\answer_manager;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\puzzle_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');

/**
 * Shared fixtures for CrossDuel baseline tests.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class baseline_base extends \advanced_testcase {
    /**
     * Create an isolated graded activity.
     *
     * @return array Activity, players and slots.
     */
    protected function puzzle(): array {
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
     * Read actual Gradebook raw credit without converting a missing row to zero.
     *
     * @param \stdClass $activity Activity.
     * @param int $userid Player.
     * @return float
     */
    protected function credit(\stdClass $activity, int $userid): float {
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
    protected function finish(): array {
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
}
