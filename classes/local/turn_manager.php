<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Resolve player directions and turn order.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Resolve player directions and turn order.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class turn_manager {
    /**
     * Resolve the direction assigned to a player.
     *
     * @param stdClass $game
     * @param int $userid
     * @return string
     */
    public static function get_user_direction(stdClass $game, int $userid): string {
        if ((int)$game->horizontalplayer === $userid) {
            return 'H';
        }

        if ((int)$game->verticalplayer === $userid) {
            return 'V';
        }

        return '';
    }

    /**
     * Check that the word belongs to the assigned direction.
     *
     * @param stdClass $row
     * @param string $userdirection
     * @return bool
     */
    public static function word_allowed(stdClass $row, string $userdirection): bool {
        return $userdirection !== '' && $row->direction === $userdirection;
    }

    /**
     * Check for outstanding words in one direction.
     *
     * @param array $layoutrows
     * @param array $solvedwordids
     * @param string $direction
     * @return bool
     */
    public static function has_unsolved_direction_words(array $layoutrows, array $solvedwordids, string $direction): bool {
        foreach ($layoutrows as $row) {
            if ($row->direction !== $direction) {
                continue;
            }

            if (!isset($solvedwordids[(int)$row->wordid])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prefer the partner when they still have words to solve.
     *
     * @param stdClass $game
     * @param array $layoutrows
     * @param array $solvedwordids
     * @param int $currentuserid
     * @return int
     */
    public static function get_next_turn(stdClass $game, array $layoutrows, array $solvedwordids, int $currentuserid): int {
        $a = (int)$game->playera;
        $b = (int)$game->playerb;
        $other = $currentuserid === $a ? $b : $a;
        foreach ([$other, $currentuserid] as $player) {
            $direction = (int)$game->horizontalplayer === $player ? 'H' : 'V';
            if (self::has_unsolved_direction_words($layoutrows, $solvedwordids, $direction)) {
                return $player;
            }
        }

        return (int)$game->currentturn;
    }
}
