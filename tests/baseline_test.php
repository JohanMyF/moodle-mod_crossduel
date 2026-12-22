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
 * Check authoring, solo play and grade recalculation.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\answer_manager;
use mod_crossduel\local\attempt_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/baseline_base.php');

/**
 * Check authoring, solo play and grade recalculation.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class baseline_test extends baseline_base {
    /**
     * Invalid lines must not alter the order of playable words.
     */
    public function test_authoring(): void {
        $words = crossduel_parse_wordlist(" Cat |Pet\r\n\nBad\n|Missing\nA|B|C\nCar|Vehicle");
        $this->assertSame(['CAT', 'CAR'], array_column($words, 'normalizedword'));
        $this->assertSame([1, 2], array_column($words, 'sortorder'));
    }

    /**
     * Answer checking should tolerate case and whitespace.
     */
    public function test_answers(): void {
        $row = (object)['normalizedword' => 'CAT', 'wordid' => 7];
        $this->assertTrue(answer_manager::is_correct(' cat ', $row));
        $this->assertFalse(answer_manager::is_correct('car', $row));
        $this->assertNull(answer_manager::find_target_row([$row], 8));
    }

    /**
     * A second submission must not earn duplicate solo credit.
     */
    public function test_solo(): void {
        [$activity, $a, $b, $rows] = $this->puzzle();
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $a);
        for ($i = 0; $i < 2; $i++) {
            attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'CAT', true);
        }
        $this->assertEquals(40, crossduel_get_user_grade_record($activity, $a)->rawgrade);
        $this->assertEquals(0, crossduel_get_user_grade_record($activity, $b)->rawgrade);
    }

    /**
     * A shared finish awards both learners full credit.
     */
    public function test_pair_completion(): void {
        $this->finish();
    }

    /**
     * Rebuilding one learner's grade should retain the shared award.
     */
    public function test_individual_regrade(): void {
        [$activity, , $b] = $this->finish();
        crossduel_update_grades($activity, $b);
        $this->assertEquals(80, $this->credit($activity, $b), 'Player B after individual recalculation');
    }

    /**
     * Partial solo progress must not erase a completed shared award.
     */
    public function test_bulk_regrade(): void {
        [$activity, $a, $b, $rows] = $this->finish();
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $a);
        attempt_manager::store_attempt_word($attempt->id, $rows[0]->wordid, 'CAT', true);
        crossduel_update_grades($activity);
        $this->assertEquals(80, $this->credit($activity, $a), 'Player A after bulk recalculation');
        $this->assertEquals(80, $this->credit($activity, $b));
    }

    /**
     * Clear raw grades in the test database to expose missing multiplayer-only records.
     */
    public function test_rebuild_without_solo_attempts(): void {
        global $DB;
        [$activity, $a, $b] = $this->finish();
        $itemid = $DB->get_field('grade_items', 'id', [
            'itemtype' => 'mod',
            'itemmodule' => 'crossduel',
            'iteminstance' => $activity->id,
        ], MUST_EXIST);
        $DB->set_field('grade_grades', 'rawgrade', 0, ['itemid' => $itemid]);
        crossduel_update_grades($activity);
        $this->assertEquals(80, $this->credit($activity, $a));
        $this->assertEquals(80, $this->credit($activity, $b));
    }
}
