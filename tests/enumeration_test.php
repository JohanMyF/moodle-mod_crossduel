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
 * Answer format checks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\answer_manager;

/**
 * Check how answer lengths and optional separators are handled.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class enumeration_test extends \advanced_testcase {
    /**
     * Only letters and digits occupy cells.
     */
    public function test_word_parts(): void {
        $this->assertSame('5-9', answer_manager::enumeration('cross-sectional'));
        $this->assertSame('3-10', answer_manager::enumeration('non-parametric'));
        $this->assertSame('5, 6', answer_manager::enumeration('South Africa'));
        $this->assertSame('5', answer_manager::enumeration('ZORRO'));
    }

    /**
     * Check both typed forms against the stored answer.
     */
    public function test_optional_separator(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/crossduel/lib.php');
        $words = crossduel_parse_wordlist('non-parametric|A type of statistical test');
        $row = (object)$words[0];
        $this->assertSame(13, $row->wordlength);
        $this->assertTrue(answer_manager::is_correct('NON-PARAMETRIC', $row));
        $this->assertTrue(answer_manager::is_correct('nonparametric', $row));
        $this->assertFalse(answer_manager::is_correct('parametric', $row));
    }
}
