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
 * Puzzle layout helper logic for mod_crossduel.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use core_text;
use stdClass;

/**
 * Translate approved crossword placements into clues and board cells.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class puzzle_manager {
    /**
     * Fetch active slots with their associated words and clues.
     *
     * @param int $crossduelid
     * @return array
     */
    public static function get_approved_layout_rows(int $crossduelid): array {
        global $DB;

        $sql = "
            SELECT
                ls.id AS layoutslotid,
                ls.crossduelid,
                ls.wordid,
                ls.direction,
                ls.startrow,
                ls.startcol,
                ls.cluenumber,
                ls.placementorder,
                ls.isactive,
                w.rawword,
                w.normalizedword,
                w.cluetext,
                w.wordlength,
                w.sortorder
            FROM {crossduel_layoutslot} ls
            JOIN {crossduel_word} w
              ON w.id = ls.wordid
            WHERE ls.crossduelid = :crossduelid
              AND ls.isactive = 1
            ORDER BY ls.cluenumber ASC, ls.placementorder ASC
        ";

        return $DB->get_records_sql($sql, ['crossduelid' => $crossduelid]);
    }

    /**
     * Populate the crossword cells from approved placements.
     *
     * @param array $layoutrows
     * @return array
     */
    public static function build_grid(array $layoutrows): array {
        $grid = [];

        foreach ($layoutrows as $row) {
            $word = $row->normalizedword;
            $length = core_text::strlen($word);

            for ($i = 0; $i < $length; $i++) {
                $letter = core_text::substr($word, $i, 1);

                if ($row->direction === 'H') {
                    $gridrow = (int)$row->startrow;
                    $gridcol = (int)$row->startcol + $i;
                } else {
                    $gridrow = (int)$row->startrow + $i;
                    $gridcol = (int)$row->startcol;
                }

                if (!isset($grid[$gridrow])) {
                    $grid[$gridrow] = [];
                }

                $grid[$gridrow][$gridcol] = $letter;
            }
        }

        return $grid;
    }

    /**
     * Calculate the extent of the crossword.
     *
     * @param array $layoutrows
     * @return array
     */
    public static function get_bounds(array $layoutrows): array {
        $bounds = [
            'minrow' => 0,
            'maxrow' => 0,
            'mincol' => 0,
            'maxcol' => 0,
        ];

        $first = true;

        foreach ($layoutrows as $row) {
            $length = (int)$row->wordlength;

            if ($row->direction === 'H') {
                $minrow = (int)$row->startrow;
                $maxrow = (int)$row->startrow;
                $mincol = (int)$row->startcol;
                $maxcol = (int)$row->startcol + $length - 1;
            } else {
                $minrow = (int)$row->startrow;
                $maxrow = (int)$row->startrow + $length - 1;
                $mincol = (int)$row->startcol;
                $maxcol = (int)$row->startcol;
            }

            if ($first) {
                $bounds['minrow'] = $minrow;
                $bounds['maxrow'] = $maxrow;
                $bounds['mincol'] = $mincol;
                $bounds['maxcol'] = $maxcol;
                $first = false;
            } else {
                $bounds['minrow'] = min($bounds['minrow'], $minrow);
                $bounds['maxrow'] = max($bounds['maxrow'], $maxrow);
                $bounds['mincol'] = min($bounds['mincol'], $mincol);
                $bounds['maxcol'] = max($bounds['maxcol'], $maxcol);
            }
        }

        return $bounds;
    }

    /**
     * Read a letter at the requested coordinates when present.
     *
     * @param array $grid
     * @param int $row
     * @param int $col
     * @return string|null
     */
    public static function get_grid_cell(array $grid, int $row, int $col): ?string {
        if (!isset($grid[$row])) {
            return null;
        }

        if (!array_key_exists($col, $grid[$row])) {
            return null;
        }

        return $grid[$row][$col];
    }

    /**
     * Give clues sharing a starting square its board number for display only.
     *
     * @param array $layoutrows Approved slots in original placement order.
     * @return array Copies with original keys and word IDs, ordered by displayed number.
     */
    public static function get_display_rows(array $layoutrows): array {
        $numbers = self::get_startcell_numbers($layoutrows);
        $displayrows = [];
        foreach ($layoutrows as $id => $row) {
            $item = clone $row;
            $item->cluenumber = $numbers[(int)$row->startrow . ':' . (int)$row->startcol];
            $displayrows[$id] = $item;
        }
        uasort($displayrows, static function ($left, $right): int {
            return $left->cluenumber <=> $right->cluenumber;
        });
        return $displayrows;
    }

    /**
     * Separate across clues from down clues.
     *
     * @param array $layoutrows
     * @return array
     */
    public static function split_clues(array $layoutrows): array {
        $across = [];
        $down = [];

        foreach ($layoutrows as $row) {
            $item = [
                'wordid' => (int)$row->wordid,
                'cluenumber' => (int)$row->cluenumber,
                'clue' => $row->cluetext,
                'word' => $row->rawword,
                'normalized' => $row->normalizedword,
                'length' => (int)$row->wordlength,
                'direction' => $row->direction,
            ];

            if ($row->direction === 'H') {
                $across[] = $item;
            } else {
                $down[] = $item;
            }
        }

        return [
            'across' => $across,
            'down' => $down,
        ];
    }

    /**
     * Map starting coordinates to displayed clue numbers.
     *
     * @param array $layoutrows
     * @return array
     */
    public static function get_startcell_numbers(array $layoutrows): array {
        $numbers = [];

        foreach ($layoutrows as $row) {
            $key = (int)$row->startrow . ':' . (int)$row->startcol;

            if (!isset($numbers[$key])) {
                $numbers[$key] = (int)$row->cluenumber;
            } else {
                $numbers[$key] = min($numbers[$key], (int)$row->cluenumber);
            }
        }

        return $numbers;
    }

    /**
     * Enumerate the coordinates occupied by a placed word.
     *
     * @param stdClass $row
     * @return array
     */
    public static function get_word_cells(stdClass $row): array {
        $cells = [];
        $word = $row->normalizedword;
        $length = core_text::strlen($word);

        for ($i = 0; $i < $length; $i++) {
            $letter = core_text::substr($word, $i, 1);

            if ($row->direction === 'H') {
                $gridrow = (int)$row->startrow;
                $gridcol = (int)$row->startcol + $i;
            } else {
                $gridrow = (int)$row->startrow + $i;
                $gridcol = (int)$row->startcol;
            }

            $cells[] = [
                'row' => $gridrow,
                'col' => $gridcol,
                'letter' => $letter,
            ];
        }

        return $cells;
    }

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

        $visible = self::opening_hints($rows, $percent);
        foreach ($rows as $row) {
            if (isset($solved[(int)$row->wordid])) {
                foreach (self::get_word_cells($row) as $cell) {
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
            foreach (self::get_word_cells($row) as $cell) {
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
        $revealed = [];
        $allcells = [];

        foreach ($layoutrows as $row) {
            $wordcells = self::get_word_cells($row);

            if (!empty($wordcells)) {
                $firstcell = $wordcells[0];
                $firstkey = $firstcell['row'] . ':' . $firstcell['col'];
                $revealed[$firstkey] = true;
            }

            foreach ($wordcells as $cell) {
                $allcells[] = $cell;
            }
        }

        $uniqueoccupied = [];

        foreach ($allcells as $cell) {
            $key = $cell['row'] . ':' . $cell['col'];
            $uniqueoccupied[$key] = true;
        }

        $totaloccupied = count($uniqueoccupied);

        if ($totaloccupied > 0) {
            $targetcount = (int)ceil(($revealpercent / 100) * $totaloccupied);
            $targetcount = max(1, $targetcount);

            if (count($revealed) < $targetcount) {
                foreach ($allcells as $cell) {
                    $key = $cell['row'] . ':' . $cell['col'];

                    if (!isset($revealed[$key])) {
                        $revealed[$key] = true;
                    }

                    if (count($revealed) >= $targetcount) {
                        break;
                    }
                }
            }
        }

        foreach ($layoutrows as $row) {
            if (!isset($solvedwordids[(int)$row->wordid])) {
                continue;
            }

            $wordcells = self::get_word_cells($row);

            foreach ($wordcells as $cell) {
                $key = $cell['row'] . ':' . $cell['col'];
                $revealed[$key] = true;
            }
        }

        return $revealed;
    }

    /**
     * Prepare grid cells for rendering the crossword.
     *
     * @param array $grid
     * @param array $bounds
     * @param array $revealedcells
     * @param array $startcellnumbers
     * @return array
     */
    public static function build_matrix(array $grid, array $bounds, array $revealedcells, array $startcellnumbers = []): array {
        $rows = [];

        if (empty($grid)) {
            return $rows;
        }

        for ($row = $bounds['minrow']; $row <= $bounds['maxrow']; $row++) {
            $rowcells = [];

            for ($col = $bounds['mincol']; $col <= $bounds['maxcol']; $col++) {
                $cell = self::get_grid_cell($grid, $row, $col);
                $key = $row . ':' . $col;
                $isempty = ($cell === null);
                $isrevealed = isset($revealedcells[$key]);
                $hasnumber = isset($startcellnumbers[$key]);

                $rowcells[] = [
                'row' => $row,
                'col' => $col,
                'letter' => $isempty ? '' : $cell,
                'displayletter' => (!$isempty && $isrevealed) ? $cell : '',
                'revealed' => $isrevealed,
                'isrevealed' => $isrevealed,
                'isempty' => $isempty,
                'isfilled' => !$isempty,
                'hasnumber' => $hasnumber,
                'number' => $hasnumber ? (string)$startcellnumbers[$key] : '',
                ];
            }

            $rows[] = [
            'cells' => $rowcells,
            ];
        }

        return $rows;
    }
}
