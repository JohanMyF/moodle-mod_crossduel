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
 * Check participant access and revoked permissions.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel;

use mod_crossduel\external\get_game_state;
use mod_crossduel\external\get_lobby_state;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/sentinel_base.php');

/**
 * Check participant access and revoked permissions.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class sentinel_test extends sentinel_base {
    /**
     * A player receives only the game for the selected activity.
     */
    public function test_player_scope(): void {
        $data = $this->scenario();
        $this->setUser($data->first);
        $this->assertNotEquals($data->one->gameid, $data->two->gameid);
        $this->assertEquals($data->one->gameid, get_game_state::execute($data->one->cmid)['gameid']);
        $this->assertEquals($data->one->gameid, get_lobby_state::execute($data->one->cmid)['latestgameid']);
    }

    /**
     * Enrolment alone must not expose another pair's game.
     */
    public function test_observer(): void {
        $data = $this->scenario();
        $this->setUser($data->observer);
        $this->assertEquals(0, get_game_state::execute($data->one->cmid)['hasgame']);
        $this->assertEquals(0, get_lobby_state::execute($data->one->cmid)['latestgameid']);
        $this->assertFalse(has_capability('mod/crossduel:addinstance', $data->one->context));
    }

    /**
     * Removing play permission must prevent access to both state services.
     */
    public function test_revoked_play(): void {
        global $DB;
        $data = $this->scenario();
        $role = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/crossduel:play', CAP_PROHIBIT, $role, $data->one->context->id, true);
        $this->setUser($data->first);
        $this->assertFalse(has_capability('mod/crossduel:play', $data->one->context));
        foreach ([get_game_state::class, get_lobby_state::class] as $service) {
            try {
                $service::execute($data->one->cmid);
                $this->fail('Expected play permission to be enforced by ' . $service);
            } catch (\required_capability_exception $exception) {
                $this->assertInstanceOf(\required_capability_exception::class, $exception);
            }
        }
    }
}
