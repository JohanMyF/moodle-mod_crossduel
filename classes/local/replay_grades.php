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
 * Count finished boards once per participant.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Count finished boards once per participant.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replay_grades {
    /**
     * Aggregate solo results and both multiplayer roles in one query.
     *
     * @param stdClass $activity Settings.
     * @param int $userid Zero for the entire class.
     * @return array
     */
    private static function results(stdClass $activity, int $userid): array {
        global $DB;
        $sql = "SELECT scores.userid, COUNT(1) AS finished, MAX(scores.mark) AS best, AVG(scores.mark) AS meanmark
                  FROM (SELECT userid, solomark AS mark
                          FROM {crossduel_attempt}
                         WHERE crossduelid = ? AND status = 'completed'
                     UNION ALL
                        SELECT playera AS userid, playerascore AS mark
                          FROM {crossduel_game}
                         WHERE crossduelid = ? AND status = 'completed'
                     UNION ALL
                        SELECT playerb AS userid, playerbscore AS mark
                          FROM {crossduel_game}
                         WHERE crossduelid = ? AND status = 'completed') scores
                 WHERE scores.userid > 0";
        $params = array_fill(0, 3, $activity->id);
        if ($userid) {
            $sql .= ' AND scores.userid = ?';
            $params[] = $userid;
        }
        return $DB->get_records_sql($sql . ' GROUP BY scores.userid', $params);
    }

    /**
     * Prepare a gradebook entry.
     *
     * @param stdClass $activity Settings.
     * @param stdClass $row Aggregate result.
     * @return stdClass
     */
    private static function grade(stdClass $activity, stdClass $row): stdClass {
        $mark = empty($activity->useaverage) ? $row->best : $row->meanmark;
        $maximum = (float)$activity->grade;
        return crossduel_make_grade((int)$row->userid, 100 * $mark / $maximum, $maximum);
    }

    /**
     * Get a learner's grade, leaving uncompleted work ungraded.
     *
     * @param stdClass $activity Settings.
     * @param int $userid Learner.
     * @return stdClass|null
     */
    public static function record(stdClass $activity, int $userid): ?stdClass {
        $row = self::results($activity, $userid)[$userid] ?? null;
        return $row ? self::grade($activity, $row) : null;
    }

    /**
     * Rebuild grades for all finishers.
     *
     * @param stdClass $activity Settings.
     */
    public static function rebuild(stdClass $activity): void {
        $grades = [];
        foreach (self::results($activity, 0) as $id => $row) {
            $grades[$id] = self::grade($activity, $row);
        }
        crossduel_grade_item_update($activity, $grades ?: null);
    }

    /**
     * Refresh each player's own history.
     *
     * @param stdClass $activity Settings.
     * @param stdClass $game Completed game.
     */
    public static function publish_pair(stdClass $activity, stdClass $game): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/crossduel/lib.php');
        foreach ([$game->playera, $game->playerb] as $id) {
            if ($id > 0) {
                crossduel_update_user_grade($activity, (int)$id);
            }
        }
    }

    /**
     * Explain the cumulative result even during a later attempt.
     *
     * @param stdClass $activity Settings.
     * @param int $userid Learner.
     * @return string
     */
    public static function summary(stdClass $activity, int $userid): string {
        $row = self::results($activity, $userid)[$userid] ?? null;
        if (!$row || $activity->grade <= 0) {
            return '';
        }
        return get_string('replayresult', 'crossduel', [
            'count' => $row->finished,
            'method' => get_string(empty($activity->useaverage) ? 'replayhighest' : 'replayaverage', 'crossduel'),
            'mark' => format_float(self::grade($activity, $row)->rawgrade, 2),
            'maximum' => format_float($activity->grade, 2),
        ]);
    }
}
