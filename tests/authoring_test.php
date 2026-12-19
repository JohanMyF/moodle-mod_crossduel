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
 * Teacher preview and approval checks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');
require_once($CFG->dirroot . '/mod/crossduel/locallib.php');

/**
 * Check the relationship between teacher input, preview and saved slots.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class authoring_test extends \advanced_testcase {
    /**
     * Check approval on a fresh course module, including word identities.
     *
     * @param string $text Teacher input.
     * @param array $lines Source lines in placement order.
     */
    private function approve(string $text, array $lines): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $module = $generator->create_module('crossduel', [
            'course' => $course->id,
            'name' => 'Teacher preview',
            'grade' => 80,
            'wordlist' => $text,
        ]);
        $activity = $DB->get_record('crossduel', ['id' => $module->id], '*', MUST_EXIST);
        $entries = crossduel_preview_parse_wordlist($activity->wordlist);
        $draft = crossduel_generate_draft_layout($entries);
        $this->assertSame($lines, array_column($draft['placed'], 'line'));
        crossduel_preview_save_approved_layout($activity, $draft);
        $this->assertEquals(1, $DB->get_field('crossduel', 'layoutapproved', ['id' => $activity->id]));
        $slots = $DB->get_records('crossduel_layoutslot', ['crossduelid' => $activity->id], 'placementorder');
        $this->assertCount(count($lines), $slots);
        $starts = [];
        foreach (array_values($slots) as $i => $slot) {
            $position = $slot->startrow . ':' . $slot->startcol;
            $starts[$position] ??= $i + 1;
            $this->assertEquals($starts[$position], $slot->cluenumber);
            $this->assertEquals($i + 1, $slot->placementorder);
            $word = $DB->get_record('crossduel_word', ['id' => $slot->wordid], '*', MUST_EXIST);
            $this->assertEquals($activity->id, $word->crossduelid);
            $this->assertSame($draft['placed'][$i]['normalized'], $word->normalizedword);
            $this->assertSame($draft['placed'][$i]['clue'], $word->cluetext);
        }
    }

    /**
     * Shared starts must agree with the board without changing saved word identities.
     */
    public function test_shared_start_numbers(): void {
        $slots = [];
        $examples = [
            [1, 'AUTHENTICATION', 'H', 50, 50],
            [4, 'ALGORITHM', 'V', 50, 50],
            [18, 'FUNCTION', 'H', 48, 46],
            [44, 'FILE', 'V', 48, 46],
            [25, 'BACKUP', 'V', 42, 56],
            [47, 'BYTE', 'H', 42, 56],
            [49, 'ROW', 'H', 43, 46],
        ];
        foreach ($examples as [$number, $word, $direction, $row, $col]) {
            $slots[$number] = (object)[
                'wordid' => 100 + $number,
                'cluenumber' => $number,
                'direction' => $direction,
                'startrow' => $row,
                'startcol' => $col,
                'normalizedword' => $word,
                'rawword' => $word,
                'cluetext' => 'Clue ' . $number,
                'wordlength' => strlen($word),
            ];
        }
        $display = \mod_crossduel\local\puzzle_manager::get_display_rows($slots);
        $clues = \mod_crossduel\local\puzzle_manager::split_clues($display);
        $this->assertSame([1, 18, 25, 49], array_column($clues['across'], 'cluenumber'));
        $this->assertSame([1, 18, 25], array_column($clues['down'], 'cluenumber'));
        $this->assertSame([104, 144, 125], array_column($clues['down'], 'wordid'));
        $this->assertSame(44, $slots[44]->cluenumber);
        $this->assertSame(18, $display[44]->cluenumber);
        $this->assertSame(118, $display[18]->wordid);
    }

    /**
     * Keep consecutive source lines working.
     */
    public function test_consecutive(): void {
        $this->approve("CAT|Pet\nCAR|Vehicle", [1, 2]);
    }

    /**
     * A blank separator must not prevent approval.
     */
    public function test_separator(): void {
        $this->approve("CAT|Pet\n\nCAR|Vehicle", [1, 3]);
    }

    /**
     * Place the longest word first without losing the original source lines.
     */
    public function test_longest_first(): void {
        $this->approve("CAT|Pet\r\n  \r\n\r\nCART|Wagon", [4, 1]);
    }

    /**
     * Words without a crossing stay outside the approved board.
     */
    public function test_skipped_word(): void {
        $this->approve("CAT|Pet\nZIP|Fastener\n\nCAR|Vehicle", [1, 4]);
    }
}
