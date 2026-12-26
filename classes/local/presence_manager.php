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
 * Presence and partner discovery helper logic for mod_crossduel.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use context_module;
use stdClass;

/**
 * Presence and partner discovery helper logic for Cross Duel.
 */
class presence_manager {
    /**
     * Record the last time this user visited the activity.
     *
     * @param int $crossduelid
     * @param int $userid
     * @return void
     */
    public static function touch_presence(int $crossduelid, int $userid): void {
        global $DB;

        $lock = record_lock::acquire("presence:$crossduelid:$userid");
        try {
            $record = $DB->get_record('crossduel_presence', [
                'crossduelid' => $crossduelid,
                'userid' => $userid,
            ], '*', IGNORE_MISSING);

            if ($record) {
                $record->lastseen = time();
                $DB->update_record('crossduel_presence', $record);
                return;
            }

            $record = new stdClass();
            $record->crossduelid = $crossduelid;
            $record->userid = $userid;
            $record->lastseen = time();

            $DB->insert_record('crossduel_presence', $record);
        } finally {
            $lock->release();
        }
    }

    /**
     * Format a last-seen timestamp for the lobby.
     *
     * @param int $lastseen
     * @return string
     */
    public static function get_presence_label(int $lastseen): string {
        return get_string('presence_lastseen', 'crossduel', userdate($lastseen));
    }

    /**
     * Compare the solo progress percentage with the activity threshold.
     *
     * @param stdClass $crossduel
     * @param int $userid
     * @return bool
     */
    public static function user_has_passed_activity(stdClass $crossduel, int $userid): bool {
        $percentage = crossduel_get_user_solved_percentage((int)$crossduel->id, $userid);
        $passpercentage = isset($crossduel->passpercentage) ? (float)$crossduel->passpercentage : 60.0;

        return $percentage >= $passpercentage;
    }

    /**
     * Find recently present users eligible to receive an invitation.
     *
     * @param stdClass $crossduel
     * @param stdClass $course
     * @param context_module $context
     * @param int $currentuserid
     * @return array
     */
    public static function get_available_multiplayer_partners(
        stdClass $crossduel,
        stdClass $course,
        context_module $context,
        int $currentuserid
    ): array {
        global $DB;

        if ((int)$course->id !== (int)$crossduel->course) {
            return [];
        }

        if (self::user_has_passed_activity($crossduel, $currentuserid)) {
            return [];
        }
        // Ask Moodle for the eligible enrolments once, including module-level permission overrides.
        [$enrolled, $params] = get_enrolled_sql($context, 'mod/crossduel:play', 0, true);
        $scope = invitation_policy::scope($crossduel, $context, $currentuserid);
        $params['cdinstance'] = (int)$crossduel->id;
        $params['cdself'] = $currentuserid;
        $params['expirega'] = game_control::cutoff();
        $params['expiregb'] = game_control::cutoff();
        $params['gamea'] = (int)$crossduel->id;
        $params['gameb'] = (int)$crossduel->id;
        $params['cdcutoff'] = time() - 180;
        $join = $scope ? 'LEFT JOIN' : 'JOIN';
        $sql = "SELECT u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename, p.lastseen
                  FROM {user} u
                  JOIN ($enrolled) eligible ON eligible.id = u.id
                 $join {crossduel_presence} p ON p.userid = u.id AND p.crossduelid = :cdinstance
                       AND p.lastseen >= :cdcutoff
                 WHERE u.id <> :cdself
                   AND u.deleted = 0 AND u.suspended = 0
                   AND NOT EXISTS (
                       SELECT 1 FROM {crossduel_game} ga
                        WHERE ga.crossduelid = :gamea AND ga.playera = u.id AND ga.lefta = 0
                          AND (ga.status IN ('active', 'completed')
                               OR (ga.status = 'invited' AND ga.timecreated > :expirega))
                   )
                   AND NOT EXISTS (
                       SELECT 1 FROM {crossduel_game} gb
                        WHERE gb.crossduelid = :gameb AND gb.playerb = u.id AND gb.leftb = 0
                          AND (gb.status IN ('active', 'completed')
                               OR (gb.status = 'invited' AND gb.timecreated > :expiregb))
                   )";
        $candidates = $DB->get_records_sql($sql, $params);
        if (!$candidates) {
            return [];
        }

        $peers = game_control::peers($context, $currentuserid);
        if ($peers !== null) {
            $candidates = array_intersect_key($candidates, $peers);
        }
        $candidates = invitation_policy::filter($course, $context, $candidates, $scope);
        return self::below_threshold($crossduel, $candidates);
    }

    /**
     * Apply the solo cut-off even to learners who are away from the activity.
     *
     * @param stdClass $crossduel Activity.
     * @param array $candidates Eligible learners.
     * @return array
     */
    private static function below_threshold(stdClass $crossduel, array $candidates): array {
        global $DB;
        $total = crossduel_count_approved_words((int)$crossduel->id);
        $threshold = (float)($crossduel->passpercentage ?? 60);
        $sql = "SELECT a.userid, COUNT(aw.id) AS solved
                  FROM {crossduel_attempt} a
                  JOIN {crossduel_attempt_word} aw ON aw.attemptid = a.id AND aw.issolved = 1
                 WHERE a.crossduelid = :activity AND a.historyslot = 0
              GROUP BY a.userid";
        $counts = $DB->get_records_sql_menu($sql, ['activity' => $crossduel->id]);
        $available = [];
        foreach ($candidates as $user) {
            $percentage = $total > 0 ? (($counts[$user->id] ?? 0) / $total) * 100.0 : 0.0;
            if ($percentage >= $threshold) {
                continue;
            }
            $user->crossduel_lastactive = $user->lastseen ? self::get_presence_label((int)$user->lastseen)
                : get_string('scopeoffline', 'crossduel');
            unset($user->lastseen);
            $available[] = $user;
        }

        usort($available, function ($a, $b) {
            return strcmp(fullname($a), fullname($b));
        });
        return $available;
    }
}
