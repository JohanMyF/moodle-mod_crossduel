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
use mod_crossduel\local\clue_display;
use mod_crossduel\local\presence_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/baseline_base.php');

/**
 * Verify display, form references and first writes.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class release_checks_test extends baseline_base {
    /**
     * A newer form invalidates its predecessor and a submission cannot be reused.
     */
    public function test_single_use_reference(): void {
        [$activity] = $this->puzzle();
        $activity->wordpenalty = 0.25;
        $previous = answer_feedback::issue($activity);
        $current = answer_feedback::issue($activity);
        $this->assertFalse(answer_feedback::consume($activity, ''));
        $this->assertFalse(answer_feedback::consume($activity, $previous));
        $other = clone $activity;
        $other->id++;
        $this->assertFalse(answer_feedback::consume($other, $current));
        $this->assertTrue(answer_feedback::consume($activity, $current));
        $this->assertFalse(answer_feedback::consume($activity, $current));
    }

    /**
     * The actual template must escape punctuation exactly once.
     */
    public function test_clue_display(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $text = clue_display::plain('Salt & pepper, x < y', \context_system::instance());
        $this->assertSame('Salt & pepper, x < y', $text);
        $html = $OUTPUT->render_from_template('mod_crossduel/clues_panel', [
            'hasacross' => true,
            'across' => [['clue' => $text, 'cluenumber' => 1, 'length' => 4]],
        ]);
        $this->assertStringContainsString('Salt &amp; pepper', $html);
        $this->assertStringContainsString('x &lt; y', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Repeated writes must leave one record and keep a solved word solved.
     */
    public function test_first_writes(): void {
        global $DB;
        [$activity, $user, , $rows] = $this->puzzle();
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $user);
        $again = attempt_manager::get_or_create_attempt($activity->id, $user);
        $this->assertEquals($attempt->id, $again->id);
        presence_manager::touch_presence($activity->id, $user);
        presence_manager::touch_presence($activity->id, $user);
        $keys = ['crossduelid' => $activity->id, 'userid' => $user];
        $this->assertEquals(1, $DB->count_records('crossduel_presence', $keys));
        $word = $rows[0]->wordid;
        attempt_manager::store_attempt_word($attempt->id, $word, 'CAT', true);
        attempt_manager::store_attempt_word($attempt->id, $word, 'DOG', false);
        $keys = ['attemptid' => $attempt->id, 'wordid' => $word];
        $answer = $DB->get_record('crossduel_attempt_word', $keys, '*', MUST_EXIST);
        $this->assertEquals(0, $answer->wrongcount);
        $this->assertEquals(1, $answer->issolved);
    }
}
