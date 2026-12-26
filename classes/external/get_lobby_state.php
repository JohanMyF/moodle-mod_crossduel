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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Lobby state service for CrossDuel.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_single_structure;
use context_module;

/**
 * Report lobby changes to the current learner.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_lobby_state extends external_api {
    /**
     * Describe the course module identifier accepted by the service.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * Return the current state for the authorised caller.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        global $DB, $USER;

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid]
        );

        $cm = get_coursemodule_from_id('crossduel', $params['cmid'], 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);

        self::validate_context($context);
        require_capability('mod/crossduel:play', $context);

        $crossduel = $DB->get_record('crossduel', ['id' => $cm->instance], '*', MUST_EXIST);

        $cutoff = \mod_crossduel\local\game_control::cutoff();
        $latestgame = $DB->get_records_select(
            'crossduel_game',
            'crossduelid = ? AND (playera = ? OR playerb = ?) AND (status <> ? OR timecreated > ?)',
            [$crossduel->id, $USER->id, $USER->id, 'invited', $cutoff],
            'id DESC',
            '*',
            0,
            1
        );

        $latestgame = $latestgame ? reset($latestgame) : false;

        $pendinginvites = $DB->count_records_select(
            'crossduel_game',
            'crossduelid = ? AND playerb = ? AND status = ? AND timecreated > ?',
            [$crossduel->id, $USER->id, 'invited', $cutoff]
        );

        return [
            'pendinginvitecount' => $pendinginvites,
            'latestgameid' => $latestgame ? (int)$latestgame->id : 0,
            'latestgamestatus' => $latestgame ? (string)$latestgame->status : '',
            'latesttimemodified' => $latestgame ? (int)$latestgame->timemodified : 0,
            'latestlastmovetime' => $latestgame ? (int)$latestgame->lastmovetime : 0,
        ];
    }

    /**
     * Describe the response fields returned to the browser.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'pendinginvitecount' => new external_value(PARAM_INT, 'Pending invites'),
            'latestgameid' => new external_value(PARAM_INT, 'Latest game id'),
            'latestgamestatus' => new external_value(PARAM_TEXT, 'Game status'),
            'latesttimemodified' => new external_value(PARAM_INT, 'Modified time'),
            'latestlastmovetime' => new external_value(PARAM_INT, 'Last move time'),
        ]);
    }
}
