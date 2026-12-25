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

use mod_crossduel\local\answer_feedback;
use mod_crossduel\local\attempt_manager;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\scoring;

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
final class scoring_test extends baseline_base {
    /**
     * Check decimal separators, limits and repeated guesses.
     */
    public function test_fraction_range(): void {
        foreach (['0', '0.25', '0,25', '.5', '1', '1.0000'] as $value) {
            $this->assertTrue(scoring::valid($value));
        }
        foreach (['', '25%', '1.1', '-0.1', '0.00001', '0.5x'] as $value) {
            $this->assertFalse(scoring::valid($value));
        }
        $this->assertEquals(1, scoring::retained(0, 99));
        $this->assertEquals(0.5, scoring::retained(0.25, 2));
        $this->assertEquals(0, scoring::retained(0.25, 9));
        $this->assertEquals(0, scoring::retained(1, 1));
    }

    /**
     * Test that settings lock after activity use, including changes to who loses marks.
     */
    public function test_rule_lock(): void {
        $original = (object)['wordpenalty' => 0.25, 'sharedpenalty' => 0];
        $this->assertTrue(crossduel_rules_changed($original, (object)['sharedpenalty' => 1]));
        $this->assertTrue(crossduel_rules_changed($original, (object)['wordpenalty' => 0]));
        $this->assertFalse(crossduel_rules_changed($original, (object)['wordpenalty' => '0.2500']));
    }

    /**
     * The final mistake cannot cost more than the remaining credit.
     */
    public function test_feedback_floor(): void {
        $activity = (object)['wordpenalty' => 0.75, 'grade' => 100];
        $numbers = (object)['unit' => format_float(5, 2), 'lost' => format_float(1.25, 2), 'left' => format_float(0, 2)];
        $this->assertSame(get_string('lostword', 'crossduel', $numbers), answer_feedback::message($activity, 20, 2, 'wrong'));
        $numbers->lost = format_float(0, 2);
        $this->assertSame(get_string('lostword', 'crossduel', $numbers), answer_feedback::message($activity, 20, 3, 'wrong'));
        $this->assertSame(get_string('earnedword', 'crossduel', $numbers), answer_feedback::message($activity, 20, 3, 'right'));
    }

    /**
     * Repeated misses cannot consume the next word or erase an earned mark.
     */
    public function test_capped_solo_mark(): void {
        [$activity, $user, , $rows] = $this->puzzle();
        $activity->wordpenalty = 0.25;
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $user);
        for ($i = 0; $i < 6; $i++) {
            attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'DOG', false);
        }
        attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'CAT', true);
        attempt_manager::store_attempt_word($attempt->id, $rows[1]->wordid, 'BUS', false);
        attempt_manager::store_attempt_word($attempt->id, $rows[1]->wordid, 'CAR', true);
        attempt_manager::store_attempt_word($attempt->id, $rows[1]->wordid, 'BUS', false);
        crossduel_update_user_grade($activity, $user);
        $this->assertEquals(30, $this->credit($activity, $user));
        crossduel_update_grades($activity);
        $this->assertEquals(30, $this->credit($activity, $user));
    }

    /**
     * One wrong answer affects only its author.
     */
    public function test_individual_deduction(): void {
        $this->check_pair(0, 80);
    }

    /**
     * A shared penalty persists for both learners.
     */
    public function test_shared_deduction(): void {
        $this->check_pair(1, 70);
    }

    /**
     * Exercise the actual game and grade APIs.
     *
     * @param int $shared Penalty setting.
     * @param int $partner Expected mark for player B.
     */
    private function check_pair(int $shared, int $partner): void {
        global $DB;
        [$activity, $a, $b, $rows] = $this->puzzle();
        $activity->wordpenalty = 0.25;
        $activity->sharedpenalty = $shared;
        $DB->update_record('crossduel', $activity);
        multiplayer_manager::create_invitation($activity, $a, $b);
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        multiplayer_manager::accept_invitation($game);
        multiplayer_manager::store_move($game, $rows, $a, $rows[0], 'DOG', false);
        multiplayer_manager::store_move($game, $rows, $b, $rows[1], 'CAR', true);
        multiplayer_manager::store_move($game, $rows, $a, $rows[0], 'CAT', true);
        multiplayer_manager::finalize_if_complete($game, $rows);
        $this->assertEquals(70, $this->credit($activity, $a));
        $this->assertEquals($partner, $this->credit($activity, $b));
        crossduel_update_grades($activity, $a);
        $this->assertEquals(70, $this->credit($activity, $a));
        crossduel_update_grades($activity);
        $this->assertEquals(70, $this->credit($activity, $a));
        $this->assertEquals($partner, $this->credit($activity, $b));
    }
}
