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
 * Privacy provider for mod_crossduel.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;

/**
 * Privacy provider for Cross Duel.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider
{
    /**
     * Describe the personal data stored by Cross Duel.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('crossduel_attempt', [
            'userid' => 'privacy:metadata:crossduel_attempt:userid',
            'historyslot' => 'privacy:metadata:crossduel_attempt:historyslot',
            'solomark' => 'privacy:metadata:crossduel_attempt:solomark',
            'status' => 'privacy:metadata:crossduel_attempt:status',
            'timecreated' => 'privacy:metadata:crossduel_attempt:timecreated',
            'timemodified' => 'privacy:metadata:crossduel_attempt:timemodified',
        ], 'privacy:metadata:crossduel_attempt');

        $collection->add_database_table('crossduel_attempt_word', [
            'attemptid' => 'privacy:metadata:crossduel_attempt_word:attemptid',
            'wordid' => 'privacy:metadata:crossduel_attempt_word:wordid',
            'wrongcount' => 'privacy:metadata:crossduel_attempt_word:wrongcount',
            'issolved' => 'privacy:metadata:crossduel_attempt_word:issolved',
            'useranswer' => 'privacy:metadata:crossduel_attempt_word:useranswer',
            'timeanswered' => 'privacy:metadata:crossduel_attempt_word:timeanswered',
        ], 'privacy:metadata:crossduel_attempt_word');

        $collection->add_database_table('crossduel_game', [
            'lefta' => 'privacy:metadata:crossduel_game:lefta',
            'leftb' => 'privacy:metadata:crossduel_game:leftb',
            'playerascore' => 'privacy:metadata:crossduel_game:playerascore',
            'playera' => 'privacy:metadata:crossduel_game:playera',
            'playerbscore' => 'privacy:metadata:crossduel_game:playerbscore',
            'playerb' => 'privacy:metadata:crossduel_game:playerb',
            'horizontalplayer' => 'privacy:metadata:crossduel_game:horizontalplayer',
            'verticalplayer' => 'privacy:metadata:crossduel_game:verticalplayer',
            'currentturn' => 'privacy:metadata:crossduel_game:currentturn',
            'status' => 'privacy:metadata:crossduel_game:status',
            'lastmove' => 'privacy:metadata:crossduel_game:lastmove',
            'lastplayer' => 'privacy:metadata:crossduel_game:lastplayer',
            'lastmovetime' => 'privacy:metadata:crossduel_game:lastmovetime',
            'timecreated' => 'privacy:metadata:crossduel_game:timecreated',
            'timemodified' => 'privacy:metadata:crossduel_game:timemodified',
        ], 'privacy:metadata:crossduel_game');

        $collection->add_database_table('crossduel_move', [
            'userid' => 'privacy:metadata:crossduel_move:userid',
            'wordid' => 'privacy:metadata:crossduel_move:wordid',
            'direction' => 'privacy:metadata:crossduel_move:direction',
            'submittedanswer' => 'privacy:metadata:crossduel_move:submittedanswer',
            'correct' => 'privacy:metadata:crossduel_move:correct',
            'pointsawarded' => 'privacy:metadata:crossduel_move:pointsawarded',
            'movesummary' => 'privacy:metadata:crossduel_move:movesummary',
            'timecreated' => 'privacy:metadata:crossduel_move:timecreated',
        ], 'privacy:metadata:crossduel_move');

        $collection->add_database_table('crossduel_presence', [
            'userid' => 'privacy:metadata:crossduel_presence:userid',
            'lastseen' => 'privacy:metadata:crossduel_presence:lastseen',
        ], 'privacy:metadata:crossduel_presence');

        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Get contexts containing data for a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        $sql = "
            SELECT DISTINCT ctx.id
              FROM {context} ctx
              JOIN {course_modules} cm
                ON cm.id = ctx.instanceid
              JOIN {modules} m
                ON m.id = cm.module
               AND m.name = :modname
              LEFT JOIN {crossduel_attempt} a
                ON a.crossduelid = cm.instance
               AND a.userid = :userid1
              LEFT JOIN {crossduel_presence} p
                ON p.crossduelid = cm.instance
               AND p.userid = :userid2
              LEFT JOIN {crossduel_game} g
                ON g.crossduelid = cm.instance
               AND (g.playera = :userid3 OR g.playerb = :userid4)
              LEFT JOIN {crossduel_move} mv
                ON mv.gameid = g.id
               AND mv.userid = :userid5
             WHERE ctx.contextlevel = :contextlevel
               AND (
                    a.id IS NOT NULL OR
                    p.id IS NOT NULL OR
                    g.id IS NOT NULL OR
                    mv.id IS NOT NULL
               )
        ";

        $params = [
            'modname' => 'crossduel',
            'userid1' => $userid,
            'userid2' => $userid,
            'userid3' => $userid,
            'userid4' => $userid,
            'userid5' => $userid,
            'contextlevel' => CONTEXT_MODULE,
        ];

        $contextlist->add_from_sql($sql, $params);

        return $contextlist;
    }

    /**
     * Export all user data for approved contexts.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        $userid = $contextlist->get_user()->id;

        $contexts = [];
        foreach ($contextlist as $context) {
            if ($context instanceof context_module) {
                $contexts[$context->id] = $context;
            }
        }

        if (empty($contexts)) {
            return;
        }

        $contexttocrossduel = self::get_crossduelids_from_contexts($contexts);
        if (empty($contexttocrossduel)) {
            return;
        }

        foreach (array_chunk($contexttocrossduel, 200, true) as $batch) {
            progress_export::export_batch($userid, array_intersect_key($contexts, $batch), $batch);
        }
    }

    /**
     * Delete all user data for all users in a context.
     *
     * @param context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        $crossduelid = self::get_crossduelid_from_context($context);
        if (!$crossduelid) {
            return;
        }

        require_once(__DIR__ . '/../../lib.php');
        crossduel_clear_progress((int)$crossduelid);
    }

    /**
     * Delete user data for approved contexts.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = $contextlist->get_user()->id;

        $contexts = [];
        foreach ($contextlist as $context) {
            if ($context instanceof context_module) {
                $contexts[$context->id] = $context;
            }
        }

        if (empty($contexts)) {
            return;
        }

        $contexttocrossduel = self::get_crossduelids_from_contexts($contexts);
        if (empty($contexttocrossduel)) {
            return;
        }

        self::erase_participants(array_values($contexttocrossduel), [(int)$userid]);
    }

    /**
     * Get the users who have data in the specified context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        $crossduelid = self::get_crossduelid_from_context($context);
        if (!$crossduelid) {
            return;
        }

        $userlist->add_from_sql(
            'userid',
            "SELECT DISTINCT userid
               FROM {crossduel_attempt}
              WHERE crossduelid = :crossduelid1",
            ['crossduelid1' => $crossduelid]
        );

        $userlist->add_from_sql(
            'userid',
            "SELECT DISTINCT userid
               FROM {crossduel_presence}
              WHERE crossduelid = :crossduelid2",
            ['crossduelid2' => $crossduelid]
        );

        $userlist->add_from_sql(
            'userid',
            "SELECT DISTINCT mv.userid
               FROM {crossduel_move} mv
               JOIN {crossduel_game} g
                 ON g.id = mv.gameid
              WHERE g.crossduelid = :crossduelid3",
            ['crossduelid3' => $crossduelid]
        );

        $userlist->add_from_sql(
            'playera',
            "SELECT DISTINCT playera
               FROM {crossduel_game}
              WHERE crossduelid = :crossduelid4
                AND playera > 0",
            ['crossduelid4' => $crossduelid]
        );

        $userlist->add_from_sql(
            'playerb',
            "SELECT DISTINCT playerb
               FROM {crossduel_game}
              WHERE crossduelid = :crossduelid5
                AND playerb > 0",
            ['crossduelid5' => $crossduelid]
        );
    }

    /**
     * Delete user data for multiple users in one context.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        $crossduelid = self::get_crossduelid_from_context($context);
        if (!$crossduelid) {
            return;
        }

        $userids = array_map('intval', $userlist->get_userids());
        if (empty($userids)) {
            return;
        }

        self::erase_participants([$crossduelid], $userids);
    }

    /**
     * Erase approved users' records within the selected activities as one transaction.
     *
     * @param int[] $activities Approved CrossDuel instance ids.
     * @param int[] $users Approved user ids.
     */
    private static function erase_participants(array $activities, array $users): void {
        global $DB;

        $activities = array_unique(array_filter(array_map('intval', $activities)));
        $users = array_unique(array_filter(array_map('intval', $users)));
        if (!$activities || !$users) {
            return;
        }

        $transaction = $DB->start_delegated_transaction();
        foreach (array_chunk($activities, 200) as $activitybatch) {
            foreach (array_chunk($users, 200) as $userbatch) {
                self::erase_batch($activitybatch, $userbatch);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Erase records for bounded sets of users and activities.
     *
     * @param array $activities Activity identifiers.
     * @param array $users Learner identifiers.
     */
    private static function erase_batch(array $activities, array $users): void {
        global $DB;
        [$activitysql, $activityparams] = $DB->get_in_or_equal(array_values($activities), SQL_PARAMS_NAMED, 'activity');
        [$usersql, $userparams] = $DB->get_in_or_equal(array_values($users), SQL_PARAMS_NAMED, 'learner');
        [$othersql, $otherparams] = $DB->get_in_or_equal(array_values($users), SQL_PARAMS_NAMED, 'partner');
        $scope = "crossduelid $activitysql AND userid $usersql";
        $params = $activityparams + $userparams;

        $attemptids = $DB->get_fieldset_select('crossduel_attempt', 'id', $scope, $params);
        foreach (array_chunk($attemptids, 200) as $attemptbatch) {
            $DB->delete_records_list('crossduel_attempt_word', 'attemptid', $attemptbatch);
        }
        $DB->delete_records_select('crossduel_attempt', $scope, $params);
        $DB->delete_records_select('crossduel_presence', $scope, $params);

        $games = $DB->get_records_select(
            'crossduel_game',
            "crossduelid $activitysql AND (playera $usersql OR playerb $othersql)",
            $params + $otherparams
        );
        foreach (array_chunk($games, 200, true) as $gamebatch) {
            [$gamesql, $gameparams] = $DB->get_in_or_equal(array_keys($gamebatch), SQL_PARAMS_NAMED, 'game');
            $DB->delete_records_select('crossduel_move', "gameid $gamesql AND userid $usersql", $gameparams + $userparams);
            $removed = array_fill_keys($users, true);
            foreach ($gamebatch as $game) {
                self::remove_participants($game, $removed);
            }
        }
    }

    /**
     * Release a partner from an unfinished game without changing a completed award.
     *
     * @param \stdClass $game Affected game.
     * @param array $removed Set of erased user ids.
     */
    private static function remove_participants(\stdClass $game, array $removed): void {
        global $DB;

        $changes = (object)['id' => $game->id, 'timemodified' => time()];
        foreach (['playera', 'playerb', 'horizontalplayer', 'verticalplayer', 'currentturn', 'lastplayer'] as $field) {
            if (isset($removed[(int)$game->$field])) {
                if (in_array($field, ['playera', 'playerb'], true)) {
                    $changes->{'left' . substr($field, -1)} = 0;
                    $changes->{$field . 'score'} = 0;
                }
                $changes->$field = 0;
            }
        }
        if (in_array($game->status, ['invited', 'active'], true)) {
            $changes->status = 'cancelled';
            $changes->currentturn = 0;
        }
        $DB->update_record('crossduel_game', $changes);
    }

    /**
     * Resolve Cross Duel instance ids for multiple module contexts.
     *
     * @param array $contexts
     * @return array
     */
    protected static function get_crossduelids_from_contexts(array $contexts): array {
        global $DB;

        $contexttocrossduel = [];
        $cmids = [];

        foreach ($contexts as $contextid => $context) {
            if ($context instanceof context_module) {
                $cmids[$contextid] = (int)$context->instanceid;
            }
        }

        if (empty($cmids)) {
            return $contexttocrossduel;
        }

        $records = [];
        foreach (array_chunk($cmids, 200) as $batch) {
            [$insql, $params] = $DB->get_in_or_equal($batch, SQL_PARAMS_NAMED);

            $sql = "SELECT cm.id AS cmid, cm.instance
                      FROM {course_modules} cm
                      JOIN {modules} m ON m.id = cm.module
                     WHERE cm.id $insql AND m.name = :modname";
            $records += $DB->get_records_sql($sql, $params + ['modname' => 'crossduel']);
        }

        $cmidtoinstance = [];
        foreach ($records as $record) {
            $cmidtoinstance[(int)$record->cmid] = (int)$record->instance;
        }

        foreach ($cmids as $contextid => $cmid) {
            if (isset($cmidtoinstance[$cmid])) {
                $contexttocrossduel[$contextid] = $cmidtoinstance[$cmid];
            }
        }

        return $contexttocrossduel;
    }

    /**
     * Resolve the Cross Duel instance id from a module context.
     *
     * @param context $context
     * @return int
     */
    protected static function get_crossduelid_from_context(context $context): int {
        global $DB;

        if (!$context instanceof context_module) {
            return 0;
        }

        $sql = "
            SELECT cm.instance
              FROM {course_modules} cm
              JOIN {modules} m
                ON m.id = cm.module
             WHERE cm.id = :cmid
               AND m.name = :modname
        ";

        $record = $DB->get_record_sql($sql, [
            'cmid' => $context->instanceid,
            'modname' => 'crossduel',
        ], IGNORE_MISSING);

        if (!$record) {
            return 0;
        }

        return (int)$record->instance;
    }
}
