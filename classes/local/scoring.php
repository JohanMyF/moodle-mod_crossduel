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
 * Calculate word credit and preserve completed player awards.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Calculate word credit and preserve completed player awards.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scoring {
    /**
     * Accept decimal fractions, including a local decimal comma.
     *
     * @param string $value Fraction of a word.
     * @return bool
     */
    public static function valid(string $value): bool {
        return (bool)preg_match('/^(?:0|0?[.,][0-9]{1,4}|1(?:[.,]0{1,4})?)$/D', trim($value));
    }

    /**
     * Validate direct module updates as well as form submissions.
     *
     * @param stdClass $data Submitted settings.
     */
    public static function settings(stdClass $data): void {
        foreach (['allowreplay', 'useaverage'] as $field) {
            if (isset($data->$field) && !in_array((string)$data->$field, ['0', '1'], true)) {
                throw new \moodle_exception('invalidsetting', 'crossduel');
            }
        }
        if (isset($data->wordpenalty)) {
            if (!self::valid((string)$data->wordpenalty)) {
                throw new \moodle_exception('penaltyinvalid', 'crossduel');
            }
            $data->wordpenalty = (float)str_replace(',', '.', (string)$data->wordpenalty);
        }
        if (isset($data->sharedpenalty) && !in_array((string)$data->sharedpenalty, ['0', '1'], true)) {
            throw new \moodle_exception('penaltyinvalid', 'crossduel');
        }
    }

    /**
     * Fraction retained for this word, calculated before rounding marks.
     *
     * @param float $rate Penalty fraction.
     * @param int $wrong Incorrect responses on this word.
     * @return float
     */
    public static function retained(float $rate, int $wrong): float {
        return max(0, 10000 - (int)round($rate * 10000) * $wrong) / 10000;
    }

    /**
     * Record marks once, before partner data can be removed by a privacy request.
     *
     * @param stdClass $activity Activity.
     * @param stdClass $game Completed game.
     * @param int $total Number of placed words.
     */
    public static function finish(stdClass $activity, stdClass $game, int $total): void {
        global $DB;
        $loss = [(int)$game->playera => 0.0, (int)$game->playerb => 0.0];
        $rate = (float)($activity->wordpenalty ?? 0);
        if ($rate > 0) {
            $sql = "SELECT wordid, userid, COUNT(id) AS errorsmade
                      FROM {crossduel_move}
                     WHERE gameid = ? AND correct = 0
                  GROUP BY wordid, userid";
            $mistakes = $DB->get_recordset_sql($sql, [$game->id]);
            foreach ($mistakes as $row) {
                $lost = 1 - self::retained($rate, (int)$row->errorsmade);
                foreach ($loss as $id => $amount) {
                    if ($id === (int)$row->userid || !empty($activity->sharedpenalty)) {
                        $loss[$id] = $amount + $lost;
                    }
                }
            }
            $mistakes->close();
        }
        foreach (['playera', 'playerb'] as $role) {
            $fraction = max(0, $total - $loss[$game->$role]) / max(1, $total);
            $game->{$role . 'score'} = round($fraction * ($activity->grade ?? 100), 2);
        }
    }

    /**
     * Read earned solo credit and stored completed game results for penalty boards.
     *
     * @param stdClass $activity Activity.
     * @param int $userid Zero for all players.
     * @return array Raw marks keyed by learner.
     */
    public static function marks(stdClass $activity, int $userid = 0): array {
        global $DB;
        $unit = (float)$activity->grade / max(1, crossduel_count_approved_words($activity->id));
        $sql = "SELECT a.userid, w.wrongcount, COUNT(w.id) AS solved
                  FROM {crossduel_attempt} a
             LEFT JOIN {crossduel_attempt_word} w ON w.attemptid = a.id AND w.issolved = 1
                 WHERE a.crossduelid = ? AND a.userid > 0";
        $params = [$activity->id];
        if ($userid) {
            $sql .= " AND a.userid = ?";
            $params[] = $userid;
        }
        $marks = [];
        $rows = $DB->get_recordset_sql($sql . " GROUP BY a.userid, w.wrongcount", $params);
        foreach ($rows as $row) {
            $credit = self::retained((float)$activity->wordpenalty, (int)$row->wrongcount);
            $marks[$row->userid] = ($marks[$row->userid] ?? 0) + $row->solved * $unit * $credit;
        }
        $rows->close();
        $where = 'crossduelid = ? AND status = ?';
        $params = [$activity->id, 'completed'];
        if ($userid) {
            $where .= ' AND (playera = ? OR playerb = ?)';
            $params[] = $userid;
            $params[] = $userid;
        }
        $games = $DB->get_recordset_select('crossduel_game', $where, $params, 'id ASC');
        foreach ($games as $game) {
            foreach (['playera', 'playerb'] as $role) {
                $marks[$game->$role] = (float)$game->{$role . 'score'};
            }
        }
        $games->close();
        if ($userid) {
            return [$userid => round($marks[$userid] ?? 0, 2)];
        }
        unset($marks[0]);
        return array_map(static fn($mark) => round($mark, 2), $marks);
    }
}
