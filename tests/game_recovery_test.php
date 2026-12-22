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
 * Check withdrawal, teacher recovery and groups.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\game_control;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\presence_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/lobby_base.php');

/**
 * Check withdrawal, teacher recovery and groups.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class game_recovery_test extends lobby_base {
    /**
     * A participant can withdraw, but a third learner cannot change the game.
     */
    public function test_withdrawal(): void {
        [$activity, , $context, $a, $ids] = $this->prepare_lobby(2);
        $cm = get_coursemodule_from_id('crossduel', $context->instanceid);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[0]));
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        $this->setUser($ids[1]);
        $this->assertFalse(game_control::release($cm, $game->id, 'invited'));
        $this->setUser($a);
        $this->assertFalse(game_control::release($cm, $game->id, 'active'));
        $this->assertTrue(game_control::release($cm, $game->id, 'invited'));
        $this->assertFalse(game_control::release($cm, $game->id, 'invited'));
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $ids[0]));
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[1]));
    }

    /**
     * A stale cancellation cannot terminate an accepted invitation.
     */
    public function test_end_unfinished_game(): void {
        [$activity, , $context, $a, $ids] = $this->prepare_lobby(1);
        $cm = get_coursemodule_from_id('crossduel', $context->instanceid);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[0]));
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        multiplayer_manager::accept_invitation($game);
        $this->setUser($ids[0]);
        $this->assertFalse(game_control::release($cm, $game->id, 'invited'));
        $this->assertTrue(game_control::release($cm, $game->id, 'active'));
        $this->assertNull(multiplayer_manager::get_user_current_game($activity->id, $a));
        $this->assertNull(multiplayer_manager::get_user_current_game($activity->id, $ids[0]));
    }

    /**
     * Teacher recovery must leave completed partnerships untouched.
     */
    public function test_teacher_recovery(): void {
        global $DB;
        [$activity, , $context, $a, $ids] = $this->prepare_lobby(2);
        $cm = get_coursemodule_from_id('crossduel', $context->instanceid);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[0]));
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        multiplayer_manager::accept_invitation($game);
        $this->assertTrue(game_control::release_by_teacher($cm, $game->id, 'active'));
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[1]));
        $next = multiplayer_manager::get_user_current_game($activity->id, $a);
        $DB->set_field('crossduel_game', 'status', 'completed', ['id' => $next->id]);
        $this->assertFalse(game_control::release_by_teacher($cm, $next->id, 'active'));
        $this->assertFalse(game_control::release_by_teacher($cm, $next->id, 'completed'));
        $this->assertEquals(80, crossduel_get_user_grade_record($activity, $a)->rawgrade);
    }

    /**
     * Learners must not use the teacher recovery operation.
     */
    public function test_learner_cannot_manage(): void {
        [$activity, , $context, $a, $ids] = $this->prepare_lobby(2);
        $cm = get_coursemodule_from_id('crossduel', $context->instanceid);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[0]));
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        $this->setUser($ids[1]);
        $this->expectException(\required_capability_exception::class);
        game_control::release_by_teacher($cm, $game->id, 'invited');
    }

    /**
     * Only group peers may pair when separate groups are enabled.
     */
    public function test_group_lobby(): void {
        global $DB;
        [$activity, $course, $context, $a, $ids] = $this->prepare_lobby(2);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $context->instanceid]);
        rebuild_course_cache($course->id, true);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        groups_add_member($group, $a);
        groups_add_member($group, $ids[0]);
        $this->setUser($a);
        $available = presence_manager::get_available_multiplayer_partners($activity, $course, $context, $a);
        $this->assertEquals([$ids[0]], array_column($available, 'id'));
        $this->assertTrue(game_control::eligible($context, $a, $ids[0]));
        $this->assertFalse(game_control::eligible($context, $a, $ids[1]));
        groups_remove_member($group, $ids[0]);
        $this->assertFalse(game_control::eligible($context, $a, $ids[0]));
    }
}
