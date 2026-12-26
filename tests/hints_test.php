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
 * Opening hint checks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\puzzle_manager;

/**
 * Verify shared and individual opening hints.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class hints_test extends \advanced_testcase {
    /**
     * Create a placed word.
     *
     * @param int $id Word id.
     * @param string $word Answer.
     * @param string $direction Across or down.
     * @param int $row Starting row.
     * @param int $col Starting column.
     * @return \stdClass
     */
    private function word(int $id, string $word, string $direction, int $row, int $col): \stdClass {
        return (object)[
            'wordid' => $id,
            'normalizedword' => $word,
            'direction' => $direction,
            'startrow' => $row,
            'startcol' => $col,
        ];
    }

    /**
     * Count the A in CAT and BAR only once.
     */
    public function test_crossing(): void {
        $rows = [$this->word(1, 'CAT', 'H', 2, 1), $this->word(2, 'BAR', 'V', 1, 2)];
        $settings = (object)['intelligenthints' => 1, 'revealpercent' => 10];
        $this->assertSame(['2:1' => true], puzzle_manager::get_activity_hints($settings, $rows, []));
        $settings->revealpercent = 5;
        $this->assertSame([], puzzle_manager::get_activity_hints($settings, $rows, []));
        $settings->revealpercent = 50;
        $this->assertCount(3, puzzle_manager::get_activity_hints($settings, $rows, []));
    }

    /**
     * The shared C counts once and neither CAT nor CAR is given away.
     */
    public function test_shared_start(): void {
        $rows = [$this->word(1, 'CAT', 'H', 1, 1), $this->word(2, 'CAR', 'V', 1, 1)];
        $settings = (object)['intelligenthints' => 1, 'revealpercent' => 50];
        $visible = puzzle_manager::get_activity_hints($settings, $rows, []);
        $this->assertSame(['1:1' => true, '1:3' => true, '3:1' => true], $visible);
        $this->assertSame($visible, puzzle_manager::get_activity_hints($settings, $rows, []));
        $rows[0]->wordid = 57;
        $rows[1]->wordid = 86;
        $this->assertSame($visible, puzzle_manager::get_activity_hints($settings, $rows, []));
    }

    /**
     * Do not complete a short word through another word's starting square.
     */
    public function test_short_crossing(): void {
        $rows = [$this->word(1, 'AT', 'H', 1, 1), $this->word(2, 'TRAIN', 'V', 1, 2)];
        $settings = (object)['intelligenthints' => 1, 'revealpercent' => 50];
        $visible = puzzle_manager::get_activity_hints($settings, $rows, []);
        $this->assertCount(3, $visible);
        $this->assertArrayNotHasKey('1:2', $visible);
    }

    /**
     * Correct answers add crossing letters without withdrawing existing hints.
     */
    public function test_earned_letters(): void {
        $rows = [$this->word(1, 'CAT', 'H', 2, 1), $this->word(2, 'BAR', 'V', 1, 2)];
        $settings = (object)['intelligenthints' => 1, 'revealpercent' => 10];
        $earned = puzzle_manager::get_activity_hints($settings, $rows, [2 => true]);
        $this->assertCount(4, $earned);
        $this->assertArrayHasKey('2:1', $earned);
        $this->assertArrayHasKey('2:2', $earned);
        $this->assertCount(5, puzzle_manager::get_activity_hints($settings, $rows, [1 => true, 2 => true]));
    }

    /**
     * A single letter must remain hidden, even when rounding would expose it.
     */
    public function test_small_board(): void {
        $settings = (object)['intelligenthints' => 1, 'revealpercent' => 50];
        $this->assertSame([], puzzle_manager::get_activity_hints($settings, [], []));
        $this->assertSame([], puzzle_manager::get_activity_hints($settings, [$this->word(1, 'A', 'H', 1, 1)], []));
    }

    /**
     * Prefer two safe endings over a shared start that would block both remaining hints.
     */
    public function test_two_short_words(): void {
        $rows = [$this->word(1, 'AT', 'H', 1, 1), $this->word(2, 'AN', 'V', 1, 1)];
        $settings = (object)['intelligenthints' => 1, 'revealpercent' => 50];
        $visible = puzzle_manager::get_activity_hints($settings, $rows, []);
        $this->assertCount(2, $visible);
        $this->assertArrayNotHasKey('1:1', $visible);
    }

    /**
     * Zero hides all opening hints while solved crossings remain visible.
     */
    public function test_zero_opening_hints(): void {
        $rows = [$this->word(1, 'CAT', 'H', 2, 1), $this->word(2, 'BAR', 'V', 1, 2)];
        $earned = ['2:1' => true, '2:2' => true, '2:3' => true];
        foreach ([0, 1] as $mode) {
            $settings = (object)['intelligenthints' => $mode, 'revealpercent' => 0];
            $this->assertSame([], puzzle_manager::get_activity_hints($settings, $rows, []));
            $this->assertSame($earned, puzzle_manager::get_activity_hints($settings, $rows, [1 => true]));
            $this->assertCount(5, puzzle_manager::get_activity_hints($settings, $rows, [1 => true, 2 => true]));
        }
    }

    /**
     * Older activities and older backups keep the previous hint policy.
     */
    public function test_legacy(): void {
        $rows = [$this->word(1, 'CAT', 'H', 2, 1), $this->word(2, 'BAR', 'V', 1, 2)];
        $settings = (object)['revealpercent' => 10];
        $legacy = puzzle_manager::get_revealed_cells($rows, 10, []);
        $this->assertCount(2, $legacy);
        $this->assertSame($legacy, puzzle_manager::get_activity_hints($settings, $rows, []));
        $settings->intelligenthints = 0;
        $this->assertSame($legacy, puzzle_manager::get_activity_hints($settings, $rows, []));
    }

    /**
     * New activities opt into balanced hints when created through Moodle.
     */
    public function test_new_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $module = $generator->create_module('crossduel', [
            'course' => $course->id,
            'name' => 'Opening hints',
            'wordlist' => "CAT|Pet\nBAR|Rod",
            'grade' => 80,
        ]);
        $this->assertEquals(1, $DB->get_field('crossduel', 'intelligenthints', ['id' => $module->id]));
    }
}
