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
 * Check per-word penalties and recorded marks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\attempt_manager;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\replay_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/baseline_base.php');

/**
 * Check marks after correction, completion and grade rebuilding.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class replay_test extends baseline_base {
    /**
     * Single attempts remain the default.
     */
    public function test_disabled_replay(): void {
        [$activity, $a] = $this->puzzle();
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $a);
        $this->assertEquals(0, $activity->allowreplay);
        $this->assertFalse(replay_manager::restart($activity, $a, $attempt->id, 0));
        $this->assertTrue(crossduel_rules_changed($activity, (object)['allowreplay' => 1]));
    }

    /**
     * The best score survives a lower finish.
     */
    public function test_best_replay(): void {
        $this->two_boards(0, 80);
    }

    /**
     * A lower finish changes the mean only after completion.
     */
    public function test_mean_replay(): void {
        $this->two_boards(1, 70);
    }

    /**
     * Exercise the actual gradebook after every change.
     *
     * @param int $average Policy.
     * @param int $expected Final mark.
     */
    private function two_boards(int $average, int $expected): void {
        global $DB;
        [$activity, $a, , $rows] = $this->puzzle();
        $activity->allowreplay = 1;
        $activity->useaverage = $average;
        $activity->wordpenalty = 0.25;
        $DB->update_record('crossduel', $activity);
        $first = attempt_manager::get_or_create_attempt($activity->id, $a);
        $cat = $rows[0]->wordid;
        $car = $rows[1]->wordid;
        $this->assertTrue(replay_manager::submit($activity, $first, $rows, $cat, 'CAT', true));
        $this->assertNull(crossduel_get_user_grade_record($activity, $a));
        $this->assertFalse(replay_manager::restart($activity, $a, $first->id, 0));
        $this->assertTrue(replay_manager::submit($activity, $first, $rows, $car, 'CAR', true));
        $this->assertEquals(80, $this->credit($activity, $a));
        $this->assertTrue(replay_manager::restart($activity, $a, $first->id, 0));
        $this->assertFalse(replay_manager::restart($activity, $a, $first->id, 0));
        $this->assertFalse(replay_manager::submit($activity, $first, $rows, $cat, 'DOG', false));
        $next = attempt_manager::get_or_create_attempt($activity->id, $a);
        $this->assertNotEquals($first->id, $next->id);
        $this->assertEquals(0, crossduel_get_user_solved_percentage($activity->id, $a));
        replay_manager::submit($activity, $next, $rows, $cat, 'DOG', false);
        replay_manager::submit($activity, $next, $rows, $cat, 'BAT', false);
        replay_manager::submit($activity, $next, $rows, $cat, 'CAT', true);
        crossduel_update_grades($activity);
        $this->assertEquals(80, $this->credit($activity, $a));
        replay_manager::submit($activity, $next, $rows, $car, 'CAR', true);
        $this->assertEquals($expected, $this->credit($activity, $a));
        crossduel_update_grades($activity);
        $this->assertEquals($expected, $this->credit($activity, $a));
    }

    /**
     * One player may change partners while the other reviews the first result.
     */
    public function test_partner_independence(): void {
        global $DB;
        [$activity, $a, $b, $rows] = $this->puzzle();
        $activity->allowreplay = 1;
        $activity->useaverage = 1;
        $activity->wordpenalty = 0.25;
        $DB->update_record('crossduel', $activity);
        $id = $activity->id;
        $first = attempt_manager::get_or_create_attempt($id, $a);
        multiplayer_manager::create_invitation($activity, $a, $b);
        $game = multiplayer_manager::get_user_current_game($id, $a);
        multiplayer_manager::accept_invitation($game);
        $this->assertFalse(replay_manager::restart($activity, $a, $first->id, $game->id));
        multiplayer_manager::store_move($game, $rows, $a, $rows[0], 'DOG', false);
        multiplayer_manager::store_move($game, $rows, $b, $rows[1], 'CAR', true);
        multiplayer_manager::store_move($game, $rows, $a, $rows[0], 'CAT', true);
        multiplayer_manager::finalize_if_complete($game, $rows);
        $this->assertFalse(replay_manager::restart($activity, $b, $first->id, $game->id));
        $this->assertTrue(replay_manager::restart($activity, $a, $first->id, $game->id));
        $this->assertNull(multiplayer_manager::get_user_current_game($id, $a));
        $this->assertEquals($game->id, multiplayer_manager::get_user_current_game($id, $b)->id);
        $next = attempt_manager::get_or_create_attempt($id, $a);
        replay_manager::submit($activity, $next, $rows, $rows[0]->wordid, 'CAT', true);
        replay_manager::submit($activity, $next, $rows, $rows[1]->wordid, 'CAR', true);
        crossduel_update_grades($activity);
        $this->assertEquals(75, $this->credit($activity, $a));
        $this->assertEquals(80, $this->credit($activity, $b));
        $this->assertTrue(replay_manager::restart($activity, $a, $next->id, 0));
        $c = $this->getDataGenerator()->create_user()->id;
        $this->getDataGenerator()->enrol_user($c, $activity->course, 'student');
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $c));
        $this->assertEquals($game->id, multiplayer_manager::get_user_current_game($id, $b)->id);
    }
}
