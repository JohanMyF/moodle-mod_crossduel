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
 * Game lifecycle controls for mod_crossduel.
 *
 * @package    mod_crossduel
 * @copyright  Johan Venter 2026 <johan@myfutureway.co.za>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use context_module;
use stdClass;

/**
 * Enforce group boundaries and serialise game transitions.
 */
final class game_control {
    /** @var int Minutes allowed to answer a new invitation. */
    public const INVITE_MINUTES = 15;

    /**
     * Return eligible group peers, or null when no restriction applies.
     *
     * @param context_module $context Activity context.
     * @param int $userid Learner.
     * @return array|null
     */
    public static function peers(context_module $context, int $userid): ?array {
        global $DB;

        $cm = get_coursemodule_from_id('crossduel', $context->instanceid, 0, false, MUST_EXIST);
        if (groups_get_activity_groupmode($cm) != SEPARATEGROUPS) {
            return null;
        }
        if (has_capability('moodle/site:accessallgroups', $context, $userid)) {
            return null;
        }
        $groups = groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id');
        if (!$groups) {
            return [];
        }
        $peers = [];
        foreach (array_chunk(array_keys($groups), 500) as $ids) {
            [$sql, $params] = $DB->get_in_or_equal($ids);
            $members = $DB->get_fieldset_select('groups_members', 'userid', "groupid $sql", $params);
            foreach ($members as $member) {
                $peers[$member] = true;
            }
        }
        return $peers;
    }

    /**
     * Recheck enrolment, capability and current groups before accepting a pairing.
     *
     * @param context_module $context Activity context.
     * @param int $a First player.
     * @param int $b Second player.
     * @param int $scope Invitation scope.
     * @return bool
     */
    public static function eligible(context_module $context, int $a, int $b, int $scope = 0): bool {
        global $DB;
        $sql = 'id IN (?, ?) AND suspended = 0 AND deleted = 0';
        if ((int)$DB->count_records_select('user', $sql, [$a, $b]) !== 2) {
            return false;
        }
        foreach ([$a => $b, $b => $a] as $user => $other) {
            if (!is_enrolled($context, $user, 'mod/crossduel:play', true)) {
                return false;
            }
            if (!invitation_policy::visible($context, $user, $scope)) {
                return false;
            }
            $peers = self::peers($context, $user);
            if ($peers !== null && !isset($peers[$other])) {
                return false;
            }
        }
        return $a !== $b;
    }

    /**
     * Re-read the game under a lock before changing its state.
     *
     * @param int $instance Activity instance.
     * @param int $id Game identifier.
     * @param string $expected Required state.
     * @param callable $change Operation on the fresh game.
     * @return bool
     */
    public static function change(int $instance, int $id, string $expected, callable $change): bool {
        global $DB;

        $factory = \core\lock\lock_config::get_lock_factory('mod_crossduel_game');
        $lock = $factory->get_lock('game_' . $id, 5);
        if (!$lock) {
            throw new \moodle_exception('recordbusy', 'crossduel');
        }
        try {
            $game = $DB->get_record('crossduel_game', ['id' => $id, 'crossduelid' => $instance, 'status' => $expected]);
            if (!$game || self::expired($game)) {
                return false;
            }
            return $change($game);
        } finally {
            $lock->release();
        }
    }

    /**
     * Withdraw a pending offer or release both players from an unfinished game.
     *
     * @param stdClass $cm Course module.
     * @param int $id Game identifier.
     * @param string $expected State shown on the form.
     * @return bool
     */
    public static function release(stdClass $cm, int $id, string $expected): bool {
        global $USER;

        require_capability('mod/crossduel:play', context_module::instance($cm->id));
        return self::close_game($cm, $id, $expected, (int)$USER->id);
    }

    /**
     * Release an unfinished game after checking teacher and group access.
     *
     * @param stdClass $cm Course module.
     * @param int $id Game identifier.
     * @param string $expected State shown on the form.
     * @return bool
     */
    public static function release_by_teacher(stdClass $cm, int $id, string $expected): bool {
        $context = context_module::instance($cm->id);
        require_capability('moodle/course:manageactivities', $context);
        if (groups_get_activity_groupmode($cm) == SEPARATEGROUPS) {
            require_capability('moodle/site:accessallgroups', $context);
        }
        return self::close_game($cm, $id, $expected, null);
    }

    /**
     * Close a game only while it remains in the requested unfinished state.
     *
     * @param stdClass $cm Course module.
     * @param int $id Game identifier.
     * @param string $expected State shown on the form.
     * @param int|null $userid Required participant or null for an authorised teacher.
     * @return bool
     */
    private static function close_game(stdClass $cm, int $id, string $expected, ?int $userid): bool {
        if (!in_array($expected, ['invited', 'active'], true)) {
            return false;
        }
        $close = static function (stdClass $game) use ($userid): bool {
            global $DB;

            $players = [(int)$game->playera, (int)$game->playerb];
            if ($userid !== null && !in_array($userid, $players, true)) {
                return false;
            }
            $DB->update_record('crossduel_game', (object)[
                'id' => $game->id,
                'status' => 'abandoned',
                'timemodified' => time(),
            ]);
            return true;
        };
        return self::change((int)$cm->instance, $id, $expected, $close);
    }

    /**
     * Determine the earliest acceptable invitation time.
     *
     * @return int
     */
    public static function cutoff(): int {
        return time() - self::INVITE_MINUTES * MINSECS;
    }

    /**
     * Old invitations cannot be accepted. Active games remain resumable.
     *
     * @param stdClass $game Game row.
     * @return bool
     */
    public static function expired(stdClass $game): bool {
        return $game->status === 'invited' && (int)$game->timecreated <= self::cutoff();
    }

    /**
     * Check the teacher's management rights for this activity.
     *
     * @param stdClass $cm Course module.
     * @return bool
     */
    public static function can_manage(stdClass $cm): bool {
        $context = context_module::instance($cm->id);
        if (!has_capability('moodle/course:manageactivities', $context)) {
            return false;
        }
        return groups_get_activity_groupmode($cm) != SEPARATEGROUPS ||
            has_capability('moodle/site:accessallgroups', $context);
    }
}
