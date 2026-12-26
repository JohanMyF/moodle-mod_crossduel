<?php
// This file is part of Moodle - http://moodle.org/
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
 * Single-player attempt helper logic for mod_crossduel.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Single-player attempt helper logic for Cross Duel.
 */
class attempt_manager {
    /**
     * Resume the existing solo attempt or initialise one.
     *
     * @param int $crossduelid
     * @param int $userid
     * @return stdClass
     */
    public static function get_or_create_attempt(int $crossduelid, int $userid): stdClass {
        global $DB;

        $lock = record_lock::acquire("attempt:$crossduelid:$userid");
        try {
            $attempt = $DB->get_record('crossduel_attempt', [
                'crossduelid' => $crossduelid,
                'historyslot' => 0,
                'userid' => $userid,
            ], '*', IGNORE_MISSING);

            if ($attempt) {
                return $attempt;
            }

            $attempt = new stdClass();
            $attempt->crossduelid = $crossduelid;
            $attempt->userid = $userid;
            $attempt->historyslot = 0;
            $attempt->solomark = 0;
            $attempt->status = 'inprogress';
            $attempt->timecreated = time();
            $attempt->timemodified = time();

            $attempt->id = $DB->insert_record('crossduel_attempt', $attempt);

            return $attempt;
        } finally {
            $lock->release();
        }
    }

    /**
     * Index solved words by word identifier.
     *
     * @param int $attemptid
     * @return array
     */
    public static function get_solved_word_ids(int $attemptid): array {
        global $DB;

        $records = $DB->get_records('crossduel_attempt_word', [
            'attemptid' => $attemptid,
            'issolved' => 1,
        ]);

        $wordids = [];

        foreach ($records as $record) {
            $wordids[(int)$record->wordid] = true;
        }

        return $wordids;
    }

    /**
     * Record the latest response without removing earlier credit.
     *
     * @param int $attemptid
     * @param int $wordid
     * @param string $useranswer
     * @param bool $correct
     * @return void
     */
    public static function store_attempt_word(int $attemptid, int $wordid, string $useranswer, bool $correct): void {
        global $DB;

        $lock = record_lock::acquire("answer:$attemptid:$wordid");
        try {
            $record = $DB->get_record('crossduel_attempt_word', [
                'attemptid' => $attemptid,
                'wordid' => $wordid,
            ], '*', IGNORE_MISSING);

            if ($record) {
                if ($record->issolved) {
                    return;
                }
                $record->wrongcount += (int)!$correct;
                $record->useranswer = $useranswer;
                $record->timeanswered = time();

                if ($correct) {
                    $record->issolved = 1;
                }

                $DB->update_record('crossduel_attempt_word', $record);
                return;
            }

            $record = new stdClass();
            $record->attemptid = $attemptid;
            $record->wordid = $wordid;
            $record->wrongcount = (int)!$correct;
            $record->issolved = $correct ? 1 : 0;
            $record->useranswer = $useranswer;
            $record->timeanswered = time();

            $DB->insert_record('crossduel_attempt_word', $record);
        } finally {
            $lock->release();
        }
    }

    /**
     * Update solo completion against the approved layout.
     *
     * @param stdClass $attempt
     * @param array $layoutrows
     * @param array $solvedwordids
     * @return void
     */
    public static function update_attempt_completion(stdClass $attempt, array $layoutrows, array $solvedwordids): void {
        global $DB;

        $requiredwordids = [];

        foreach ($layoutrows as $row) {
            $requiredwordids[(int)$row->wordid] = true;
        }

        $allsolved = true;

        foreach (array_keys($requiredwordids) as $wordid) {
            if (!isset($solvedwordids[$wordid])) {
                $allsolved = false;
                break;
            }
        }

        $newstatus = $allsolved ? 'completed' : 'inprogress';

        if ($attempt->status !== $newstatus) {
            $attempt->status = $newstatus;
            $attempt->timemodified = time();

            $DB->update_record('crossduel_attempt', $attempt);
        }
    }
}
