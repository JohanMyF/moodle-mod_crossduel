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
 * Shared fixtures for CrossDuel sentinel tests.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use core_privacy\local\request\approved_contextlist;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\presence_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');
require_once($CFG->dirroot . '/mod/crossduel/locallib.php');

/**
 * Shared fixtures for CrossDuel sentinel tests.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class sentinel_base extends \advanced_testcase {
    /**
     * Create two games, each with a different move from each player.
     *
     * @return \stdClass Test records and approved scope.
     */
    protected function scenario(): \stdClass {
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
}
