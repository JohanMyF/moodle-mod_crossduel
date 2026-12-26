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
 * Explain the mark at stake before and after a submission.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Explain the mark at stake before and after a submission.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_feedback {
    /**
     * Describe the rule in force for this board.
     *
     * @param stdClass $activity Settings.
     * @param int $total Placed words.
     * @return string
     */
    public static function rules(stdClass $activity, int $total): string {
        $unit = (float)$activity->grade / max(1, $total);
        $rate = (float)($activity->wordpenalty ?? 0);
        $details = (object)[
            'unit' => format_float($unit, 2),
            'percent' => format_float($rate * 100, 2),
            'cost' => format_float($unit * $rate, 2),
        ];
        if ($rate <= 0) {
            return get_string('freeguesses', 'crossduel', $details);
        }
        $scope = empty($activity->sharedpenalty) ? 'ownloss' : 'bothloss';
        return get_string('wordwarning', 'crossduel', $details) . ' ' . get_string($scope, 'crossduel');
    }

    /**
     * Give the consequence of the latest valid guess.
     *
     * @param stdClass $activity Settings.
     * @param int $total Placed words.
     * @param int $wrong Wrong guesses including the current one.
     * @param string $result Result code.
     * @return string
     */
    public static function message(stdClass $activity, int $total, int $wrong, string $result): string {
        $unit = (float)$activity->grade / max(1, $total);
        $rate = (float)($activity->wordpenalty ?? 0);
        $left = scoring::retained($rate, $wrong);
        $prior = scoring::retained($rate, max(0, $wrong - 1));
        $numbers = (object)[
            'unit' => format_float($unit, 2),
            'left' => format_float($unit * $left, 2),
            'lost' => format_float($unit * ($prior - $left), 2),
        ];
        if ($result === 'right') {
            return get_string('earnedword', 'crossduel', $numbers);
        }
        if (!$rate) {
            return get_string('freewrong', 'crossduel', $numbers);
        }
        return get_string('lostword', 'crossduel', $numbers);
    }

    /**
     * Describe the submission and actual next turn, including the last remaining direction.
     *
     * @param stdClass $activity Settings.
     * @param int $gameid Shared game.
     * @param int $wordid Submitted word.
     * @param int $total Placed words.
     * @param string $result Result code.
     * @return string
     */
    public static function pair(stdClass $activity, int $gameid, int $wordid, int $total, string $result): string {
        global $DB, $USER;
        $game = $DB->get_record('crossduel_game', ['id' => $gameid, 'crossduelid' => $activity->id], '*', MUST_EXIST);
        $wrong = $DB->count_records('crossduel_move', ['gameid' => $gameid, 'wordid' => $wordid, 'correct' => 0]);
        $message = self::message($activity, $total, $wrong, $result);
        if ($wrong && (float)($activity->wordpenalty ?? 0) > 0) {
            $scope = empty($activity->sharedpenalty) ? 'ownloss' : 'bothloss';
            $message .= ' ' . get_string($scope, 'crossduel');
        }
        if ($game->status === 'completed') {
            return $message . ' ' . get_string('completed_credit', 'crossduel');
        }
        $turn = (int)$game->currentturn === (int)$USER->id ? 'mp_turn_yes' : 'mp_turn_no';
        return $message . ' ' . get_string($turn, 'crossduel');
    }

    /**
     * Issue a single-use form reference for boards with penalties.
     *
     * @param stdClass $activity Settings.
     * @return string
     */
    public static function issue(stdClass $activity): string {
        global $USER;
        if (empty($activity->allowreplay) && (float)($activity->wordpenalty ?? 0) <= 0) {
            return '';
        }
        $cache = \cache::make('mod_crossduel', 'formtokens');
        $token = bin2hex(random_bytes(16));
        $cache->set('u' . $USER->id . 'a' . $activity->id, $token);
        return $token;
    }

    /**
     * Reject repeated submissions and old tabs before recording a penalty.
     *
     * @param stdClass $activity Settings.
     * @param string $submitted Cleaned reference from the submitted form.
     * @return bool
     */
    public static function consume(stdClass $activity, string $submitted): bool {
        global $USER;
        if (empty($activity->allowreplay) && (float)($activity->wordpenalty ?? 0) <= 0) {
            return true;
        }
        $cache = \cache::make('mod_crossduel', 'formtokens');
        $key = 'u' . $USER->id . 'a' . $activity->id;
        $expected = $cache->get($key);
        if (!$expected || !hash_equals($expected, $submitted)) {
            return false;
        }
        return $cache->delete($key);
    }
}
