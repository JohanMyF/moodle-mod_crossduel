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
 * Manage independent attempts and retain completed results.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Manage independent attempts and retain completed results.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replay_manager {
    /**
     * Share the invitation lock to prevent simultaneous changes of board.
     *
     * @param int $id Activity.
     * @param int $userid Learner.
     * @param callable $operation Change to perform.
     * @return bool
     */
    private static function locked(int $id, int $userid, callable $operation): bool {
        $factory = \core\lock\lock_config::get_lock_factory('mod_crossduel_player');
        $lock = $factory->get_lock($id . '_' . $userid, 5);
        if (!$lock) {
            throw new \moodle_exception('recordbusy', 'crossduel');
        }
        try {
            return $operation();
        } finally {
            $lock->release();
        }
    }

    /**
     * Restart only the exact board displayed to this participant.
     *
     * @param stdClass $activity Settings.
     * @param int $userid Learner.
     * @param int $attemptid Current solo record.
     * @param int $gameid Zero for solo.
     * @return bool
     */
    public static function restart(stdClass $activity, int $userid, int $attemptid, int $gameid): bool {
        if (empty($activity->allowreplay) || $attemptid <= 0) {
            return false;
        }
        $id = (int)$activity->id;
        return self::locked($id, $userid, function () use ($id, $userid, $attemptid, $gameid) {
            global $DB;
            $game = multiplayer_manager::get_user_current_game($id, $userid);
            $key = ['crossduelid' => $id, 'userid' => $userid, 'historyslot' => 0, 'id' => $attemptid];
            $attempt = $DB->get_record('crossduel_attempt', $key);
            if (!$attempt || (int)($game->id ?? 0) !== $gameid || ($game ?? $attempt)->status !== 'completed') {
                return false;
            }
            self::archive($attempt, $game);
            return true;
        });
    }

    /**
     * Retain responses and leave the partner's board untouched.
     *
     * @param stdClass $attempt Current attempt.
     * @param stdClass|null $game Paired board if applicable.
     */
    private static function archive(stdClass $attempt, ?stdClass $game): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $sql = 'SELECT MAX(historyslot) FROM {crossduel_attempt} WHERE crossduelid = ? AND userid = ?';
        $last = $DB->get_field_sql($sql, [$attempt->crossduelid, $attempt->userid]);
        $DB->set_field('crossduel_attempt', 'historyslot', 1 + $last, ['id' => $attempt->id]);
        if ($game) {
            $field = (int)$game->playera === (int)$attempt->userid ? 'lefta' : 'leftb';
            $DB->set_field('crossduel_game', $field, 1, ['id' => $game->id]);
        }
        attempt_manager::get_or_create_attempt($attempt->crossduelid, $attempt->userid);
        $transaction->allow_commit();
    }

    /**
     * Record a solo answer against the original board only.
     *
     * @param stdClass $activity Settings.
     * @param stdClass $attempt Displayed attempt.
     * @param array $rows Placed words.
     * @param int $wordid Selected word.
     * @param string $answer Learner response.
     * @param bool $correct Result.
     * @return bool
     */
    public static function submit(
        stdClass $activity,
        stdClass $attempt,
        array $rows,
        int $wordid,
        string $answer,
        bool $correct
    ): bool {
        $id = (int)$activity->id;
        $user = (int)$attempt->userid;
        $save = function () use ($activity, $attempt, $rows, $wordid, $answer, $correct) {
            global $DB;
            $key = ['id' => $attempt->id, 'historyslot' => 0, 'status' => 'inprogress'];
            if (!$DB->record_exists('crossduel_attempt', $key)) {
                return false;
            }
            $game = multiplayer_manager::get_user_current_game($activity->id, $attempt->userid);
            if ($game || isset(attempt_manager::get_solved_word_ids($attempt->id)[$wordid])) {
                return false;
            }
            $transaction = $DB->start_delegated_transaction();
            attempt_manager::store_attempt_word($attempt->id, $wordid, $answer, $correct);
            if ($correct) {
                self::finish_solo($activity, $attempt, $rows);
            }
            $transaction->allow_commit();
            return true;
        };
        return self::locked($id, $user, $save);
    }

    /**
     * Save a completed solo mark without counting partial progress.
     *
     * @param stdClass $activity Settings.
     * @param stdClass $attempt Solo record.
     * @param array $rows Placed words.
     */
    private static function finish_solo(stdClass $activity, stdClass $attempt, array $rows): void {
        global $DB;
        $key = ['attemptid' => $attempt->id, 'issolved' => 1];
        $words = $DB->get_records('crossduel_attempt_word', $key, '', 'wordid, wrongcount');
        $credit = 0;
        foreach ($rows as $row) {
            if (!isset($words[$row->wordid])) {
                return;
            }
            $credit += scoring::retained((float)$activity->wordpenalty, (int)$words[$row->wordid]->wrongcount);
        }
        $attempt->solomark = round($credit * $activity->grade / count($rows), 2);
        $attempt->status = 'completed';
        $attempt->timemodified = time();
        $DB->update_record('crossduel_attempt', $attempt);
        crossduel_update_user_grade($activity, $attempt->userid);
    }
}
