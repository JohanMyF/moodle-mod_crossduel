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
 * Lobby eligibility and scaling checks.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\attempt_manager;
use mod_crossduel\local\game_control;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\presence_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/crossduel/lib.php');
require_once($CFG->dirroot . '/mod/crossduel/locallib.php');
require_once($CFG->dirroot . '/group/lib.php');

/**
 * Verify which learners are available and how the query count grows.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class lobby_test extends \advanced_testcase {
    /**
     * Prepare a two-word board and the requested number of possible partners.
     *
     * @param int $count Number of partners.
     * @return array Activity, course, context, caller and partner ids.
     */
    private function prepare_lobby(int $count): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $module = $gen->create_module('crossduel', [
            'course' => $course->id,
            'name' => 'Lobby',
            'wordlist' => "CAT|Pet\nCAR|Vehicle",
            'grade' => 80,
            'passpercentage' => 50,
        ]);
        $activity = $DB->get_record('crossduel', ['id' => $module->id], '*', MUST_EXIST);
        $entries = crossduel_preview_parse_wordlist($activity->wordlist);
        crossduel_preview_save_approved_layout($activity, crossduel_generate_draft_layout($entries));
        $ids = [];
        for ($i = 0; $i <= $count; $i++) {
            $id = (int)$gen->create_user()->id;
            $gen->enrol_user($id, $course->id, 'student');
            presence_manager::touch_presence($activity->id, $id);
            $ids[] = $id;
        }
        $caller = array_shift($ids);
        return [$activity, $course, \context_module::instance($module->cmid), $caller, $ids];
    }

    /**
     * Exclude both partners while invited or playing, and restore them on decline.
     */
    public function test_busy_players(): void {
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(3);
        $this->setUser($caller);
        $lookup = fn() => presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller);
        multiplayer_manager::create_invitation($activity, $ids[0], $ids[1]);
        $game = multiplayer_manager::get_user_current_game($activity->id, $ids[0]);
        $this->assertEquals([$ids[2]], array_column($lookup(), 'id'));
        multiplayer_manager::decline_invitation($game);
        $this->assertEqualsCanonicalizing($ids, array_column($lookup(), 'id'));
        multiplayer_manager::create_invitation($activity, $ids[0], $ids[1]);
        $game = multiplayer_manager::get_user_current_game($activity->id, $ids[0]);
        multiplayer_manager::accept_invitation($game);
        $this->assertEquals([$ids[2]], array_column($lookup(), 'id'));
    }

    /**
     * Separate the pass boundary, stale presence and a visitor without enrolment.
     */
    public function test_threshold_and_presence(): void {
        global $DB;
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(3);
        $visitor = $this->getDataGenerator()->create_user();
        presence_manager::touch_presence($activity->id, $visitor->id);
        $DB->set_field('crossduel_presence', 'lastseen', time() - 600, ['userid' => $ids[1]]);
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $ids[0]);
        $key = ['crossduelid' => $activity->id, 'sortorder' => 1];
        $wordid = $DB->get_field('crossduel_word', 'id', $key, MUST_EXIST);
        attempt_manager::store_attempt_word($attempt->id, $wordid, 'CAT', true);
        $this->setUser($caller);
        $lookup = fn() => presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller);
        $this->assertEquals([$ids[2]], array_column($lookup(), 'id'));
        $activity->passpercentage = 51;
        $this->assertEqualsCanonicalizing([$ids[0], $ids[2]], array_column($lookup(), 'id'));
    }

    /**
     * An enrolled learner with a local prohibition must not be offered as a partner.
     */
    public function test_prohibited_partner(): void {
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(2);
        $role = $this->getDataGenerator()->create_role();
        assign_capability('mod/crossduel:play', CAP_PROHIBIT, $role, $context->id, true);
        role_assign($role, $ids[0], $context->id);
        $this->setUser($caller);
        $available = presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller);
        $this->assertEquals([$ids[1]], array_column($available, 'id'));
    }

    /**
     * Compare warmed lookups at two sizes on the same course.
     */
    public function test_query_growth(): void {
        global $DB;
        [$activity, $course, $context, $caller, $ids] = $this->prepare_lobby(20);
        $this->setUser($caller);
        $lookup = fn() => presence_manager::get_available_multiplayer_partners($activity, $course, $context, $caller);
        $queries = [];
        foreach ([2, 20] as $size) {
            foreach ($ids as $i => $id) {
                $seen = $i < $size ? time() : time() - 600;
                $DB->set_field('crossduel_presence', 'lastseen', $seen, ['userid' => $id]);
            }
            $this->assertCount($size, $lookup());
            $before = $DB->perf_get_queries();
            $users = $lookup();
            $queries[] = $DB->perf_get_queries() - $before;
            $this->assertEqualsCanonicalizing(array_slice($ids, 0, $size), array_column($users, 'id'));
        }
        $this->assertLessThanOrEqual($queries[0] + 2, $queries[1], 'Lobby must avoid per-partner queries.');
    }

    /**
     * A second request cannot create another invitation for the same two players.
     */
    public function test_reciprocal_invitation(): void {
        global $DB;
        [$activity, , , $a, $ids] = $this->prepare_lobby(1);
        $b = $ids[0];
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $b));
        $this->assertFalse(multiplayer_manager::create_invitation($activity, $b, $a));
        $this->assertFalse(multiplayer_manager::create_invitation($activity, $a, $b));
        $this->assertEquals(1, $DB->count_records('crossduel_game', ['crossduelid' => $activity->id]));
        $this->assertCount(1, multiplayer_manager::get_incoming_invites($activity->id, $b));
        $this->assertEmpty(multiplayer_manager::get_incoming_invites($activity->id, $a));
    }

    /**
     * A simultaneous contender must not take an occupied player. A decline allows a fresh pairing.
     */
    public function test_competing_partners(): void {
        [$activity, , , $a, $ids] = $this->prepare_lobby(2);
        [$b, $c] = $ids;
        $this->assertFalse(multiplayer_manager::create_invitation($activity, $a, $a));
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $b));
        $this->assertFalse(multiplayer_manager::create_invitation($activity, $c, $b));
        $this->assertFalse(multiplayer_manager::create_invitation($activity, $a, $c));
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        multiplayer_manager::decline_invitation($game);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $c, $b));
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $a));
    }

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
        $this->assertTrue(game_control::release($cm, $game->id, 'active', true));
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[1]));
        $next = multiplayer_manager::get_user_current_game($activity->id, $a);
        $DB->set_field('crossduel_game', 'status', 'completed', ['id' => $next->id]);
        $this->assertFalse(game_control::release($cm, $next->id, 'active', true));
        $this->assertFalse(game_control::release($cm, $next->id, 'completed', true));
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
        game_control::release($cm, $game->id, 'invited', true);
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

    /**
     * Reset clears learner state without discarding approved words or rebuilding old grades.
     */
    public function test_course_reset(): void {
        global $DB;
        [$activity, $course, , $a, $ids] = $this->prepare_lobby(1);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[0]));
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $a);
        $key = ['crossduelid' => $activity->id, 'sortorder' => 1];
        $wordid = $DB->get_field('crossduel_word', 'id', $key, MUST_EXIST);
        attempt_manager::store_attempt_word($attempt->id, $wordid, 'CAT', true);
        crossduel_update_grades($activity);
        $item = ['itemmodule' => 'crossduel', 'iteminstance' => $activity->id, 'itemtype' => 'mod'];
        $itemid = $DB->get_field('grade_items', 'id', $item, MUST_EXIST);
        $grade = ['itemid' => $itemid, 'userid' => $a];
        $this->assertTrue($DB->record_exists('grade_grades', $grade));
        $data = (object)['courseid' => $course->id];
        $this->assertSame([], crossduel_reset_userdata($data));
        $this->assertTrue(multiplayer_manager::user_is_busy($activity->id, $a));
        $data->reset_crossduel_progress = 1;
        $this->assertCount(1, crossduel_reset_userdata($data));
        foreach (['crossduel_attempt', 'crossduel_game', 'crossduel_presence'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['crossduelid' => $activity->id]));
        }
        $this->assertFalse($DB->record_exists('crossduel_attempt_word', ['attemptid' => $attempt->id]));
        $this->assertTrue($DB->record_exists('crossduel_word', $key));
        crossduel_update_grades($activity);
        $this->assertFalse($DB->record_exists('grade_grades', $grade));
    }

    /**
     * Ordinary grade updates preserve the teacher's ID number and passing grade.
     */
    public function test_preserve_grade_configuration(): void {
        global $DB;
        [$activity, , , $a] = $this->prepare_lobby(1);
        $item = ['itemmodule' => 'crossduel', 'iteminstance' => $activity->id, 'itemtype' => 'mod'];
        $DB->set_field('grade_items', 'idnumber', 'CD01', $item);
        $DB->set_field('grade_items', 'gradepass', 48, $item);
        multiplayer_manager::push_explicit_grade($activity, $a, 60);
        crossduel_update_grades($activity);
        $gradeitem = $DB->get_record('grade_items', $item, '*', MUST_EXIST);
        $this->assertSame('CD01', $gradeitem->idnumber);
        $this->assertEquals(48, $gradeitem->gradepass);
    }

    /**
     * An unanswered offer expires even when neither browser is open.
     */
    public function test_expired_offer(): void {
        global $DB;
        [$activity, $course, $context, $a, $ids] = $this->prepare_lobby(1);
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[0]));
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        $DB->set_field('crossduel_game', 'timecreated', time() - 901, ['id' => $game->id]);
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $a));
        $this->assertEmpty(multiplayer_manager::get_incoming_invites($activity->id, $ids[0]));
        $this->assertFalse(game_control::change($activity->id, $game->id, 'invited', static fn() => true));
        $this->setUser($a);
        $partners = presence_manager::get_available_multiplayer_partners($activity, $course, $context, $a);
        $this->assertEquals([$ids[0]], array_column($partners, 'id'));
        $this->assertTrue(multiplayer_manager::create_invitation($activity, $a, $ids[0]));
    }

    /**
     * A long pause in an accepted game does not erase progress.
     */
    public function test_paused_game(): void {
        global $DB;
        [$activity, , , $a, $ids] = $this->prepare_lobby(1);
        multiplayer_manager::create_invitation($activity, $a, $ids[0]);
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        multiplayer_manager::accept_invitation($game);
        $DB->set_field('crossduel_game', 'timecreated', time() - WEEKSECS, ['id' => $game->id]);
        $this->assertSame('active', multiplayer_manager::get_user_current_game($activity->id, $ids[0])->status);
    }

    /**
     * The solo threshold applies to the sender too.
     */
    public function test_sender_threshold(): void {
        global $DB;
        [$activity, $course, $context, $a] = $this->prepare_lobby(1);
        $attempt = attempt_manager::get_or_create_attempt($activity->id, $a);
        $key = ['crossduelid' => $activity->id, 'sortorder' => 1];
        $wordid = $DB->get_field('crossduel_word', 'id', $key, MUST_EXIST);
        attempt_manager::store_attempt_word($attempt->id, $wordid, 'CAT', true);
        $this->setUser($a);
        $this->assertSame([], presence_manager::get_available_multiplayer_partners($activity, $course, $context, $a));
    }

    /**
     * Teacher intervention is available with the proper course role.
     */
    public function test_teacher_list_access(): void {
        [, $course, $context, $a] = $this->prepare_lobby(1);
        $cm = get_coursemodule_from_id('crossduel', $context->instanceid);
        $this->setUser($a);
        $this->assertFalse(game_control::can_manage($cm));
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);
        $this->assertTrue(game_control::can_manage($cm));
    }

    /**
     * Editing the instructions must not renumber any word or invalidate the board.
     */
    public function test_edit_after_start(): void {
        global $DB;
        [$activity, , , $a] = $this->prepare_lobby(1);
        attempt_manager::get_or_create_attempt($activity->id, $a);
        $key = ['crossduelid' => $activity->id];
        $before = $DB->get_records('crossduel_layoutslot', $key, 'id');
        $this->assertNotEmpty($before);
        $change = (object)['instance' => $activity->id, 'intro' => 'Read the clues first.'];
        $this->assertTrue(crossduel_update_instance($change, null));
        $this->assertEquals($before, $DB->get_records('crossduel_layoutslot', $key, 'id'));
        $updated = $DB->get_record('crossduel', ['id' => $activity->id], '*', MUST_EXIST);
        $this->assertEquals(1, $updated->layoutapproved);
        $this->assertSame($change->intro, $updated->intro);
        $this->expectException(\moodle_exception::class);
        $change->wordlist = 'DOG|Pet';
        crossduel_update_instance($change, null);
    }

    /**
     * A submitted form from a different activity cannot end this game.
     */
    public function test_foreign_release(): void {
        [$activity, , , $a, $ids] = $this->prepare_lobby(1);
        multiplayer_manager::create_invitation($activity, $a, $ids[0]);
        $game = multiplayer_manager::get_user_current_game($activity->id, $a);
        $this->assertFalse(game_control::change($activity->id + 1, $game->id, 'invited', static fn() => true));
        $this->assertTrue(multiplayer_manager::user_is_busy($activity->id, $a));
    }
}
