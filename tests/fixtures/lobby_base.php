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
 * Shared fixtures for CrossDuel lobby tests.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\presence_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');
require_once($CFG->dirroot . '/mod/crossduel/locallib.php');
require_once($CFG->dirroot . '/group/lib.php');

/**
 * Shared fixtures for CrossDuel lobby tests.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class lobby_base extends \advanced_testcase {
    /**
     * Prepare a two-word board and the requested number of possible partners.
     *
     * @param int $count Number of partners.
     * @return array Activity, course, context, caller and partner ids.
     */
    protected function prepare_lobby(int $count): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $module = $gen->create_module('crossduel', [
            'course' => $course->id,
            'name' => 'Lobby',
            'wordlist' => "CAT|Pet\nCAR|Vehicle",
            'grade' => 80,
            'passpercentage' => 50,
        ]);
        $activity = $DB->get_record('crossduel', ['id' => $module->id], '*', MUST_EXIST);
        $entries = crossduel_preview_parse_wordlist($activity->wordlist);
        crossduel_preview_save_approved_layout($activity, crossduel_generate_draft_layout($entries));
        $ids = [];
        for ($i = 0; $i <= $count; $i++) {
            $id = (int)$gen->create_user()->id;
            $gen->enrol_user($id, $course->id, 'student');
            presence_manager::touch_presence($activity->id, $id);
            $ids[] = $id;
        }
        $caller = array_shift($ids);
        return [$activity, $course, \context_module::instance($module->cmid), $caller, $ids];
    }
}
