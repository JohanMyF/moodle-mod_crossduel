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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Calculate opening hints and visible cells.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use stdClass;

/**
 * Calculate opening hints and visible cells.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hint_manager {
    /**
     * Select the activity's opening rule, then reveal earned letters without moving hints.
     *
     * @param stdClass $activity Activity settings.
     * @param array $rows Approved placements in display order.
     * @param array $solved Solved word identifiers keyed by id.
     * @return array Set of visible coordinates.
     */
    public static function get_activity_hints(stdClass $activity, array $rows, array $solved): array {
        $percent = (float)$activity->revealpercent;
        if (empty($activity->intelligenthints)) {
            return self::get_revealed_cells($rows, $percent, $solved);
        }

        return self::add_solved_letters($rows, $solved, self::opening_hints($rows, $percent));
    }

    /**
     * Preserve earned letters and crossings under both opening rules.
     *
     * @param array $rows Approved words.
     * @param array $solved Solved word identifiers.
     * @param array $visible Opening hints.
     * @return array
     */
    private static function add_solved_letters(array $rows, array $solved, array $visible): array {
        foreach ($rows as $row) {
            if (isset($solved[(int)$row->wordid])) {
                foreach (puzzle_manager::get_word_cells($row) as $cell) {
                    $visible[$cell['row'] . ':' . $cell['col']] = true;
                }
            }
        }
        return $visible;
    }

    /**
     * Count each crossing once and give every word one opportunity per round.
     *
     * @param array $rows Approved placements.
     * @param float $percent Target percentage of occupied cells.
     * @return array Opening hints keyed by coordinates.
     */
    private static function opening_hints(array $rows, float $percent): array {
        $owners = [];
        $remaining = [];
        $rounds = [];
        foreach ($rows as $index => $row) {
            $keys = [];
            foreach (puzzle_manager::get_word_cells($row) as $cell) {
                $key = $cell['row'] . ':' . $cell['col'];
                $owners[$key][] = $index;
                $keys[] = $key;
            }
            $remaining[$index] = count($keys);
            foreach (self::spaced_keys($keys) as $round => $key) {
                $rounds[$round][$key] = true;
            }
        }

        $target = (int)round(count($owners) * $percent / 100, 0, PHP_ROUND_HALF_UP);
        $visible = self::select_hints($rounds, $owners, $remaining, $target);
        if (count($visible) < $target) {
            // A shared first square can block both two-letter answers. Try separate squares first.
            $separate = [];
            $shared = [];
            foreach ($rounds as $round => $cells) {
                foreach (array_keys($cells) as $key) {
                    if (count($owners[$key]) === 1) {
                        $separate[$round][$key] = true;
                    } else {
                        $shared[$round][$key] = true;
                    }
                }
            }
            $alternate = self::select_hints(array_merge($separate, $shared), $owners, $remaining, $target);
            if (count($alternate) > count($visible)) {
                return $alternate;
            }
        }
        return $visible;
    }

    /**
     * Take the first safe squares in the given order.
     *
     * @param array $rounds Groups of candidate squares.
     * @param array $owners Word indexes at each square.
     * @param array $remaining Hidden letter counts.
     * @param int $target Opening hint budget.
     * @return array Visible coordinates.
     */
    private static function select_hints(array $rounds, array $owners, array $remaining, int $target): array {
        $visible = [];
        foreach ($rounds as $round) {
            foreach (array_keys($round) as $key) {
                if (count($visible) >= $target) {
                    return $visible;
                }
                if (!isset($visible[$key]) && self::can_reveal($owners[$key], $remaining)) {
                    $visible[$key] = true;
                    foreach ($owners[$key] as $index) {
                        $remaining[$index]--;
                    }
                }
            }
        }
        return $visible;
    }

    /**
     * Check every word sharing the square, including short crossing words.
     *
     * @param array $owners Placement indexes at this square.
     * @param array $remaining Hidden letters per placement.
     * @return bool Whether a hint would leave each answer incomplete.
     */
    private static function can_reveal(array $owners, array $remaining): bool {
        foreach ($owners as $index) {
            if ($remaining[$index] <= 1) {
                return false;
            }
        }
        return true;
    }

    /**
     * Start with both ends, then bisect the gaps in breadth-first order.
     *
     * @param array $keys Ordered coordinates of one answer.
     * @return array Coordinates in hint priority order.
     */
    private static function spaced_keys(array $keys): array {
        $last = count($keys) - 1;
        if ($last < 2) {
            return $keys;
        }
        $result = [$keys[0], $keys[$last]];
        $gaps = [[0, $last]];
        for ($i = 0; isset($gaps[$i]); $i++) {
            [$left, $right] = $gaps[$i];
            if ($right - $left > 1) {
                $middle = intdiv($left + $right, 2);
                $result[] = $keys[$middle];
                $gaps[] = [$left, $middle];
                $gaps[] = [$middle, $right];
            }
        }
        return $result;
    }

    /**
     * Combine initial hints and the cells exposed by solved words.
     *
     * @param array $layoutrows
     * @param float $revealpercent
     * @param array $solvedwordids
     * @return array
     */
    public static function get_revealed_cells(array $layoutrows, float $revealpercent, array $solvedwordids): array {
        if ($revealpercent <= 0) {
            return self::add_solved_letters($layoutrows, $solvedwordids, []);
        }
        $revealed = [];
        $occupied = [];

        foreach ($layoutrows as $row) {
            $wordcells = puzzle_manager::get_word_cells($row);

            if (!empty($wordcells)) {
                $firstcell = $wordcells[0];
                $firstkey = $firstcell['row'] . ':' . $firstcell['col'];
                $revealed[$firstkey] = true;
            }

            foreach ($wordcells as $cell) {
                $occupied[$cell['row'] . ':' . $cell['col']] = true;
            }
        }

        $target = max(1, (int)ceil(($revealpercent / 100) * count($occupied)));
        foreach (array_keys($occupied) as $key) {
            if (count($revealed) >= $target) {
                break;
            }
            $revealed[$key] = true;
        }

        return self::add_solved_letters($layoutrows, $solvedwordids, $revealed);
    }
}
