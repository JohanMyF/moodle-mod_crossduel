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
 * Check turn selection, invitations and retries.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\local\answer_manager;
use mod_crossduel\local\multiplayer_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/baseline_base.php');

/**
 * Check turn selection, invitations and retries.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class turns_test extends baseline_base {
    /**
     * Invited and active games confer no credit.
     */
    public function test_unfinished_game(): void {
        global $DB;
        [$activity, $a, $b] = $this->puzzle();
        multiplayer_manager::create_invitation($activity, $a, $b);
        $this->assertEquals(0, crossduel_get_user_grade_record($activity, $a)->rawgrade);
        $game = $DB->get_record('crossduel_game', ['crossduelid' => $activity->id], '*', MUST_EXIST);
        multiplayer_manager::accept_invitation($game);
        $this->assertEquals(0, crossduel_get_user_grade_record($activity, $b)->rawgrade);
    }

    /**
     * Alternate while both directions are open and keep play moving when only one remains.
     */
    public function test_turn_choices(): void {
        $rows = [(object)['wordid' => 1, 'direction' => 'H'], (object)['wordid' => 2, 'direction' => 'V']];
        foreach ([[11, 22], [22, 11]] as [$across, $down]) {
            $game = (object)['playera' => 11, 'playerb' => 22, 'horizontalplayer' => $across, 'verticalplayer' => $down];
            foreach ([11, 22] as $current) {
                $game->currentturn = $current;
                $other = $current === 11 ? 22 : 11;
                $this->assertSame($other, multiplayer_manager::get_next_turn($game, $rows, [], $current));
                $this->assertSame($across, multiplayer_manager::get_next_turn($game, $rows, [2 => true], $current));
                $this->assertSame($down, multiplayer_manager::get_next_turn($game, $rows, [1 => true], $current));
            }
        }
    }

    /**
     * Check direction assignments and exclude a nonparticipant from both directions.
     */
    public function test_direction_assignments(): void {
        $game = (object)['horizontalplayer' => 11, 'verticalplayer' => 22];
        foreach ([11 => 'H', 22 => 'V', 33 => ''] as $id => $expected) {
            $direction = multiplayer_manager::get_user_direction($game, $id);
            $this->assertSame($expected, $direction);
            foreach (['H', 'V'] as $axis) {
                $allowed = multiplayer_manager::word_allowed((object)['direction' => $axis], $direction);
                $this->assertSame($expected === $axis, $allowed);
            }
        }
    }

    /**
     * Declining an invitation releases both players for a new invitation.
     */
    public function test_decline_and_reinvite(): void {
        global $DB;
        [$activity, $a, $b] = $this->puzzle();
        multiplayer_manager::create_invitation($activity, $a, $b);
        $pending = multiplayer_manager::get_incoming_invites($activity->id, $b);
        $this->assertCount(1, $pending);
        $this->assertEmpty(multiplayer_manager::get_incoming_invites($activity->id, $a));
        $game = reset($pending);
        multiplayer_manager::decline_invitation($game);
        $this->assertSame('declined', $DB->get_field('crossduel_game', 'status', ['id' => $game->id]));
        $this->assertEmpty(multiplayer_manager::get_incoming_invites($activity->id, $b));
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $a));
        $this->assertFalse(multiplayer_manager::user_is_busy($activity->id, $b));
        multiplayer_manager::create_invitation($activity, $b, $a);
        $this->assertCount(1, multiplayer_manager::get_incoming_invites($activity->id, $a));
        $this->assertEquals(2, $DB->count_records('crossduel_game', ['crossduelid' => $activity->id]));
    }

    /**
     * Reload after each move. B finishes down first and A must be able to retry across.
     */
    public function test_player_a_finishes_after_retry(): void {
        global $DB;
        [$activity, $a, $b, $rows] = $this->puzzle();
        multiplayer_manager::create_invitation($activity, $a, $b);
        $game = multiplayer_manager::get_user_current_game($activity->id, $b);
        multiplayer_manager::accept_invitation($game);
        $moves = [
            [$a, 0, 'DOG', false, 0, $b],
            [$b, 1, 'CAR', true, 1, $a],
            [$a, 0, 'COT', false, 1, $a],
            [$a, 0, 'CAT', true, 2, null],
        ];
        foreach ($moves as [$player, $index, $answer, $expected, $count, $next]) {
            $game = multiplayer_manager::get_user_current_game($activity->id, $player);
            $this->assertEquals($player, $game->currentturn);
            $row = $rows[$index];
            $correct = answer_manager::is_correct($answer, $row);
            $this->assertSame($expected, $correct);
            $previous = (int)$game->timemodified;
            multiplayer_manager::store_move($game, $rows, $player, $row, $answer, $correct);
            $this->assertGreaterThan($previous, (int)$game->timemodified);
            $game = $DB->get_record('crossduel_game', ['id' => $game->id], '*', MUST_EXIST);
            $this->assertCount($count, multiplayer_manager::get_solved_word_ids($game));
            multiplayer_manager::finalize_if_complete($game, $rows);
            if ($next !== null) {
                $this->assertSame('active', $game->status);
                $this->assertEquals($next, $game->currentturn);
            }
        }
        $this->assertSame('completed', $DB->get_field('crossduel_game', 'status', ['id' => $game->id]));
        $this->assertEquals(4, $DB->count_records('crossduel_move', ['gameid' => $game->id]));
        $this->assertEquals(2, $DB->count_records('crossduel_move', ['gameid' => $game->id, 'correct' => 1]));
        $this->assertEquals(80, $this->credit($activity, $a));
        $this->assertEquals(80, $this->credit($activity, $b));
    }
}
