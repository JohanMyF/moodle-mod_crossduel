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
        foreach (array_values($slots) as $i => $slot) {
            $word = $DB->get_record('crossduel_word', ['id' => $slot->wordid], '*', MUST_EXIST);
            $this->assertEquals($activity->id, $word->crossduelid);
            $this->assertSame($draft['placed'][$i]['normalized'], $word->normalizedword);
            $this->assertSame($draft['placed'][$i]['clue'], $word->cluetext);
        }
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
