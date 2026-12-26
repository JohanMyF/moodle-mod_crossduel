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
 * Check lobby availability and competing invitations.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\invitation_policy;
use mod_crossduel\local\game_control;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\presence_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/lobby_base.php');

/**
 * Check lobby availability and competing invitations.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class invitation_test extends lobby_base {
    /**
     * Check scope and wider invitations without a presence record.
     */
    public function test_wider_roster(): void {
        global $DB;
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(2);
        $this->setUser($caller);
        $DB->delete_records('crossduel_presence', ['userid' => $ids[0]]);
        $lookup = fn() => presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller);
        $this->assertEquals(0, $activity->invitescope);
        $this->assertEquals([$ids[1]], array_column($lookup(), 'id'));
        foreach ([1, 2] as $scope) {
            $activity->invitescope = $scope;
            $this->assertEqualsCanonicalizing($ids, array_column($lookup(), 'id'));
        }
        $DB->set_field('user', 'suspended', 1, ['id' => $ids[0]]);
        $this->assertEquals([$ids[1]], array_column($lookup(), 'id'));
        $this->assertFalse(game_control::eligible($context, $caller, $ids[0], 2));
    }

    /**
     * A participant-list prohibition prevents course-wide discovery.
     */
    public function test_roster_permission(): void {
        global $DB;
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(1);
        $activity->invitescope = 2;
        $DB->delete_records('crossduel_presence', ['userid' => $ids[0]]);
        $role = $this->getDataGenerator()->create_role();
        $coursecontext = $context->get_course_context();
        assign_capability('moodle/course:viewparticipants', CAP_PROHIBIT, $role, $coursecontext->id, true);
        role_assign($role, $caller, $coursecontext->id);
        $this->setUser($caller);
        $this->assertSame(0, invitation_policy::scope($activity, $context, $caller));
        $this->assertSame([], presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller));
    }

    /**
     * Course invitations must still respect separate groups.
     */
    public function test_wide_groups(): void {
        global $DB;
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(2);
        $activity->invitescope = 2;
        $DB->delete_records('crossduel_presence', ['crossduelid' => $activity->id]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $context->instanceid]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        groups_add_member($group, $caller);
        groups_add_member($group, $ids[0]);
        rebuild_course_cache($course->id, true);
        $this->setUser($caller);
        $partners = presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller);
        $this->assertEquals([$ids[0]], array_column($partners, 'id'));
        $this->assertFalse(game_control::eligible($context, $caller, $ids[1], 2));
    }

    /**
     * A future opening date must exclude learners in wider modes.
     */
    public function test_restricted_activity(): void {
        global $DB;
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(1);
        set_config('enableavailability', 1);
        $rule = ['type' => 'date', 'd' => '>=', 't' => time() + DAYSECS];
        $tree = ['op' => '&', 'c' => [$rule], 'showc' => [true]];
        $DB->set_field('course_modules', 'availability', json_encode($tree), ['id' => $context->instanceid]);
        rebuild_course_cache($course->id, true);
        $this->setUser($caller);
        foreach ([1, 2] as $scope) {
            $activity->invitescope = $scope;
            $this->assertSame([], presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller));
            $this->assertFalse(game_control::eligible($context, $caller, $ids[0], $scope));
        }
    }

    /**
     * Repeated withdrawals or declines cannot bypass the invitation budget.
     */
    public function test_invitation_limit(): void {
        global $DB;
        [$activity, , , $caller, $ids] = $this->prepare_lobby(1);
        $activity->invitescope = 2;
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue(multiplayer_manager::create_invitation($activity, $caller, $ids[0]));
            $game = multiplayer_manager::get_user_current_game($activity->id, $caller);
            multiplayer_manager::decline_invitation($game);
        }
        $this->assertFalse(multiplayer_manager::create_invitation($activity, $caller, $ids[0]));
        $DB->set_field('crossduel_game', 'timecreated', time() - HOURSECS, ['playera' => $caller]);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $caller, $ids[0]));
    }

    /**
     * A Moodle notification links to the activity without an automatic acceptance.
     */
    public function test_notification_link(): void {
        [, , $context, $caller, $ids] = $this->prepare_lobby(1);
        $this->setUser($caller);
        $cm = get_coursemodule_from_id('crossduel', $context->instanceid);
        $sink = $this->redirectMessages();
        invitation_policy::notify($cm, $ids[0]);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertEquals($ids[0], $messages[0]->useridto);
        $this->assertStringContainsString('/mod/crossduel/view.php?id=' . $cm->id, $messages[0]->contexturl);
        $this->assertStringNotContainsString('sesskey', $messages[0]->contexturl);
    }

    /**
     * Invalid invitation ranges must never widen access.
     */
    public function test_invalid_scope(): void {
        $this->expectException(\moodle_exception::class);
        invitation_policy::validate((object)['invitescope' => 3]);
    }
}
