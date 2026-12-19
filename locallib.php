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
 * Local crossword helpers.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Build a deterministic draft layout from parsed Cross Duel entries.
 *
 * Expected entry format:
 * [
 *   [
 *     'line' => 1,
 *     'word' => 'algorithm',
 *     'normalized' => 'ALGORITHM',
 *     'clue' => 'A step-by-step procedure for solving a problem',
 *     'length' => 9,
 *   ],
 *   ...
 * ]
 *
 * Return format:
 * [
 *   'success' => true,
 *   'placed' => [...],
 *   'skipped' => [...],
 *   'grid' => [...],
 *   'bounds' => [...],
 *   'warnings' => [...],
 * ]
 *
 * @param array $entries Parsed preview entries
 * @return array Draft layout result
 */
function crossduel_generate_draft_layout(array $entries): array {
    $result = [
        'success' => false,
        'placed' => [],
        'skipped' => [],
        'grid' => [],
        'bounds' => [
            'minrow' => 0,
            'maxrow' => 0,
            'mincol' => 0,
            'maxcol' => 0,
        ],
        'warnings' => [],
    ];

    if (empty($entries)) {
        $result['warnings'][] = 'No valid entries were supplied to the draft layout generator.';
        return $result;
    }

    /*
     * -------------------------------------------------------------
     * Sort by descending word length, then by original line number.
     * This makes generation deterministic and easy to reason about.
     * -------------------------------------------------------------
     */
    usort($entries, function (array $a, array $b): int {
        if ((int)$a['length'] === (int)$b['length']) {
            return ((int)$a['line'] <=> (int)$b['line']);
        }

        return ((int)$b['length'] <=> (int)$a['length']);
    });

    /*
     * -------------------------------------------------------------
     * Place the first word horizontally near the middle.
     *
     * We use a generous conceptual coordinate space around row 50/col 50.
     * This avoids negative positions in early debugging and gives us room
     * in all directions for later vertical and horizontal placements.
     * -------------------------------------------------------------
     */
    $anchor = array_shift($entries);

    $anchorrow = 50;
    $anchorcol = 50;

    $anchorplacement = [
        'line' => $anchor['line'],
        'sortorder' => $anchor['sortorder'] ?? $anchor['line'],
        'word' => $anchor['word'],
        'normalized' => $anchor['normalized'],
        'clue' => $anchor['clue'],
        'length' => $anchor['length'],
        'direction' => 'H',
        'startrow' => $anchorrow,
        'startcol' => $anchorcol,
    ];

    crossduel_write_word_to_grid($result['grid'], $anchorplacement);
    $result['placed'][] = $anchorplacement;
    crossduel_update_bounds_from_placement($result['bounds'], $anchorplacement);

    /*
     * -------------------------------------------------------------
     * Try to place each remaining word by legal intersections.
     * If no legal placement is found, skip it for now.
     * -------------------------------------------------------------
     */
    foreach ($entries as $entry) {
        $placement = crossduel_find_placement_for_entry($entry, $result['placed'], $result['grid']);

        if ($placement) {
            crossduel_write_word_to_grid($result['grid'], $placement);
            $result['placed'][] = $placement;
            crossduel_update_bounds_from_placement($result['bounds'], $placement);
        } else {
            $result['skipped'][] = $entry;
        }
    }

    if (!empty($result['placed'])) {
        $result['success'] = true;
    }

    if (!empty($result['skipped'])) {
        $result['warnings'][] = count($result['skipped']) . ' word(s) could not be safely placed in this version-1 draft.';
    }

    if (count($result['placed']) < 2) {
        $result['warnings'][] = 'Only a very small number of words could be placed. The teacher may need a friendlier word set.';
    }

    return $result;
}

/**
 * Try to find a legal placement for one word by intersecting it with any
 * already placed word.
 *
 * Strategy:
 * - If an existing word is horizontal, we try placing the new word vertical.
 * - If an existing word is vertical, we try placing the new word horizontal.
 * - We scan all matching letters between the candidate word and the placed word.
 * - The first legal placement found is accepted.
 *
 * This is deterministic because:
 * - placed words are scanned in the order they were placed
 * - letters are scanned left-to-right through each word
 *
 * @param array $entry Candidate word entry
 * @param array $placedwords Already placed words
 * @param array $grid Current grid
 * @return array|null Placement array or null if no legal placement found
 */
function crossduel_find_placement_for_entry(array $entry, array $placedwords, array $grid): ?array {
    $candidate = $entry['normalized'];
    $candidatelen = core_text::strlen($candidate);

    foreach ($placedwords as $placedword) {
        $placedtext = $placedword['normalized'];
        $placeddir = $placedword['direction'];
        $placedlen = core_text::strlen($placedtext);

        // Alternate direction relative to the already placed word.
        $newdir = ($placeddir === 'H') ? 'V' : 'H';

        for ($i = 0; $i < $candidatelen; $i++) {
            $candidatechar = core_text::substr($candidate, $i, 1);

            for ($j = 0; $j < $placedlen; $j++) {
                $placedchar = core_text::substr($placedtext, $j, 1);

                if ($candidatechar !== $placedchar) {
                    continue;
                }

                if ($placeddir === 'H') {
                    /*
                     * Existing word is horizontal.
                     * Candidate tries vertical.
                     *
                     * Existing letter position:
                     *   row = placed startrow
                     *   col = placed startcol + j
                     *
                     * Candidate letter i must land there.
                     */
                    $startrow = $placedword['startrow'] - $i;
                    $startcol = $placedword['startcol'] + $j;
                } else {
                    /*
                     * Existing word is vertical.
                     * Candidate tries horizontal.
                     *
                     * Existing letter position:
                     *   row = placed startrow + j
                     *   col = placed startcol
                     *
                     * Candidate letter i must land there.
                     */
                    $startrow = $placedword['startrow'] + $j;
                    $startcol = $placedword['startcol'] - $i;
                }

                $trialplacement = [
                    'line' => $entry['line'],
                    'sortorder' => $entry['sortorder'] ?? $entry['line'],
                    'word' => $entry['word'],
                    'normalized' => $entry['normalized'],
                    'clue' => $entry['clue'],
                    'length' => $entry['length'],
                    'direction' => $newdir,
                    'startrow' => $startrow,
                    'startcol' => $startcol,
                ];

                if (crossduel_is_placement_legal($trialplacement, $grid)) {
                    return $trialplacement;
                }
            }
        }
    }

    return null;
}

/**
 * Check whether a proposed placement is legal in the current grid.
 *
 * A placement is legal if:
 * 1. Every occupied cell either:
 *    - is empty, or
 *    - already contains the same letter
 * 2. For any new non-intersecting cell, there is no side-adjacency that would
 *    create accidental touching words.
 * 3. The cell immediately before the word and immediately after the word are empty.
 *
 * This is a cautious rule set intended to avoid ugly accidental collisions.
 *
 * @param array $placement Proposed placement
 * @param array $grid Current grid
 * @return bool True if legal
 */
function crossduel_is_placement_legal(array $placement, array $grid): bool {
    $word = $placement['normalized'];
    $length = core_text::strlen($word);
    $dir = $placement['direction'];
    $startrow = (int)$placement['startrow'];
    $startcol = (int)$placement['startcol'];

    /*
     * -------------------------------------------------------------
     * Rule 1: before/after cells must be empty
     * -------------------------------------------------------------
     */
    if ($dir === 'H') {
        if (crossduel_grid_has_cell($grid, $startrow, $startcol - 1)) {
            return false;
        }
        if (crossduel_grid_has_cell($grid, $startrow, $startcol + $length)) {
            return false;
        }
    } else {
        if (crossduel_grid_has_cell($grid, $startrow - 1, $startcol)) {
            return false;
        }
        if (crossduel_grid_has_cell($grid, $startrow + $length, $startcol)) {
            return false;
        }
    }

    /*
     * -------------------------------------------------------------
     * Rule 2: every cell must be empty or matching
     * -------------------------------------------------------------
     * Rule 3: non-intersecting cells must not side-touch another word
     * -------------------------------------------------------------
     */
    for ($i = 0; $i < $length; $i++) {
        $letter = core_text::substr($word, $i, 1);

        if ($dir === 'H') {
            $row = $startrow;
            $col = $startcol + $i;
        } else {
            $row = $startrow + $i;
            $col = $startcol;
        }

        $existing = crossduel_grid_get_cell($grid, $row, $col);

        if ($existing !== null && $existing !== $letter) {
            return false;
        }

        $isintersection = ($existing === $letter);

        /*
         * For newly occupied cells only, check side adjacency.
         *
         * Horizontal word:
         * - above and below must be empty
         *
         * Vertical word:
         * - left and right must be empty
         *
         * Intersections are exempt because they are the intended crossing.
         */
        if (!$isintersection) {
            if ($dir === 'H') {
                if (crossduel_grid_has_cell($grid, $row - 1, $col)) {
                    return false;
                }
                if (crossduel_grid_has_cell($grid, $row + 1, $col)) {
                    return false;
                }
            } else {
                if (crossduel_grid_has_cell($grid, $row, $col - 1)) {
                    return false;
                }
                if (crossduel_grid_has_cell($grid, $row, $col + 1)) {
                    return false;
                }
            }
        }
    }

    return true;
}

/**
 * Write a placed word into the grid.
 *
 * Grid format:
 * [
 *   rownumber => [
 *     colnumber => 'A',
 *     ...
 *   ],
 *   ...
 * ]
 *
 * @param array $grid Grid passed by reference
 * @param array $placement Placement data
 * @return void
 */
function crossduel_write_word_to_grid(array &$grid, array $placement): void {
    $word = $placement['normalized'];
    $length = core_text::strlen($word);
    $dir = $placement['direction'];
    $startrow = (int)$placement['startrow'];
    $startcol = (int)$placement['startcol'];

    for ($i = 0; $i < $length; $i++) {
        $letter = core_text::substr($word, $i, 1);

        if ($dir === 'H') {
            $row = $startrow;
            $col = $startcol + $i;
        } else {
            $row = $startrow + $i;
            $col = $startcol;
        }

        if (!isset($grid[$row])) {
            $grid[$row] = [];
        }

        $grid[$row][$col] = $letter;
    }
}

/**
 * Update overall grid bounds from one placement.
 *
 * @param array $bounds Bounds passed by reference
 * @param array $placement Placement data
 * @return void
 */
function crossduel_update_bounds_from_placement(array &$bounds, array $placement): void {
    $length = (int)$placement['length'];
    $dir = $placement['direction'];
    $startrow = (int)$placement['startrow'];
    $startcol = (int)$placement['startcol'];

    if ($dir === 'H') {
        $minrow = $startrow;
        $maxrow = $startrow;
        $mincol = $startcol;
        $maxcol = $startcol + $length - 1;
    } else {
        $minrow = $startrow;
        $maxrow = $startrow + $length - 1;
        $mincol = $startcol;
        $maxcol = $startcol;
    }

    if ($bounds['minrow'] === 0 && $bounds['maxrow'] === 0 && $bounds['mincol'] === 0 && $bounds['maxcol'] === 0) {
        $bounds['minrow'] = $minrow;
        $bounds['maxrow'] = $maxrow;
        $bounds['mincol'] = $mincol;
        $bounds['maxcol'] = $maxcol;
        return;
    }

    $bounds['minrow'] = min($bounds['minrow'], $minrow);
    $bounds['maxrow'] = max($bounds['maxrow'], $maxrow);
    $bounds['mincol'] = min($bounds['mincol'], $mincol);
    $bounds['maxcol'] = max($bounds['maxcol'], $maxcol);
}

/**
 * Return the letter at a grid position, or null if empty.
 *
 * @param array $grid Current grid
 * @param int $row Row number
 * @param int $col Column number
 * @return string|null
 */
function crossduel_grid_get_cell(array $grid, int $row, int $col): ?string {
    if (!isset($grid[$row])) {
        return null;
    }

    if (!array_key_exists($col, $grid[$row])) {
        return null;
    }

    return $grid[$row][$col];
}

/**
 * Check whether a grid cell is occupied.
 *
 * @param array $grid Current grid
 * @param int $row Row number
 * @param int $col Column number
 * @return bool
 */
function crossduel_grid_has_cell(array $grid, int $row, int $col): bool {
    return crossduel_grid_get_cell($grid, $row, $col) !== null;
}

/**
 * Build a simple printable rectangular matrix from a draft layout result.
 *
 * This is useful for preview rendering.
 *
 * Return format:
 * [
 *   'rows' => [
 *      [ 'A', 'L', 'G', '', '' ],
 *      ...
 *   ],
 *   'minrow' => ...,
 *   'maxrow' => ...,
 *   'mincol' => ...,
 *   'maxcol' => ...,
 * ]
 *
 * @param array $layoutresult Result from crossduel_generate_draft_layout()
 * @return array
 */
function crossduel_build_render_matrix(array $layoutresult): array {
    $matrix = [
        'rows' => [],
        'minrow' => 0,
        'maxrow' => 0,
        'mincol' => 0,
        'maxcol' => 0,
    ];

    if (empty($layoutresult['placed']) || empty($layoutresult['grid'])) {
        return $matrix;
    }

    $bounds = $layoutresult['bounds'];

    $matrix['minrow'] = (int)$bounds['minrow'];
    $matrix['maxrow'] = (int)$bounds['maxrow'];
    $matrix['mincol'] = (int)$bounds['mincol'];
    $matrix['maxcol'] = (int)$bounds['maxcol'];

    for ($row = $matrix['minrow']; $row <= $matrix['maxrow']; $row++) {
        $rowcells = [];

        for ($col = $matrix['mincol']; $col <= $matrix['maxcol']; $col++) {
            $cell = crossduel_grid_get_cell($layoutresult['grid'], $row, $col);
            $rowcells[] = ($cell === null) ? '' : $cell;
        }

        $matrix['rows'][] = $rowcells;
    }

    return $matrix;
}

/**
 * Parse the stored word list into structured rows.
 *
 * Each non-blank line must be:
 *   word|clue
 *
 * @param string $rawtext Raw word list from the activity settings
 * @return array Parsed entries
 */
function crossduel_preview_parse_wordlist(string $rawtext): array {
    $entries = [];

    $lines = preg_split('/\r\n|\r|\n/', $rawtext);

    foreach ($lines as $index => $line) {
        $parsed = crossduel_parse_wordlist($line);
        if (!$parsed) {
            continue;
        }
        $word = $parsed[0];
        $entries[] = [
            'line' => $index + 1,
            'sortorder' => count($entries) + 1,
            'word' => $word['rawword'],
            'normalized' => $word['normalizedword'],
            'clue' => $word['cluetext'],
            'length' => $word['wordlength'],
        ];
    }

    return $entries;
}

/**
 * Build a lookup of structured stored words keyed by normalized word + sort order.
 *
 * This helps us match the preview-generated placed words back to actual
 * crossduel_word table rows.
 *
 * @param int $crossduelid
 * @return array
 */
function crossduel_preview_get_stored_word_lookup(int $crossduelid): array {
    global $DB;

    $records = $DB->get_records(
        'crossduel_word',
        ['crossduelid' => $crossduelid],
        'sortorder ASC'
    );

    $lookup = [];

    foreach ($records as $record) {
        $key = $record->normalizedword . '|' . $record->sortorder;
        $lookup[$key] = $record;
    }

    return $lookup;
}

/**
 * Save the approved placed words into crossduel_layoutslot and mark the
 * activity layout as approved.
 *
 * Source lines identify words for the teacher. Stored order counts only valid entries.
 *
 * @param stdClass $crossduel
 * @param array $layoutresult
 * @return void
 */
function crossduel_preview_save_approved_layout(stdClass $crossduel, array $layoutresult): void {
    global $DB;

    $lookup = crossduel_preview_get_stored_word_lookup((int)$crossduel->id);

    $transaction = $DB->start_delegated_transaction();

    // Remove any previous stored layout for this activity.
    $DB->delete_records('crossduel_layoutslot', ['crossduelid' => $crossduel->id]);

    $startnumbers = [];
    $placementorder = 1;

    foreach ($layoutresult['placed'] as $placed) {
        $key = $placed['normalized'] . '|' . $placed['sortorder'];

        if (!isset($lookup[$key])) {
            // Fail safely if we cannot match a placed word back to its source row.
            throw new moodle_exception(
                'Could not match a placed word back to its stored crossduel_word record: ' . $placed['normalized']
            );
        }

        $storedword = $lookup[$key];

        $record = new stdClass();
        $record->crossduelid = $crossduel->id;
        $record->wordid = $storedword->id;
        $record->direction = $placed['direction'];
        $record->startrow = $placed['startrow'];
        $record->startcol = $placed['startcol'];
        // Keep the first placement number at each start, including a later crossing in the other direction.
        $startkey = (int)$record->startrow . ':' . (int)$record->startcol;
        $startnumbers[$startkey] ??= $placementorder;
        $record->cluenumber = $startnumbers[$startkey];
        $record->placementorder = $placementorder;
        $record->isactive = 1;

        $DB->insert_record('crossduel_layoutslot', $record);

        $placementorder++;
    }

    $crossduel->layoutapproved = 1;
    $crossduel->timemodified = time();
    $DB->update_record('crossduel', $crossduel);

    $transaction->allow_commit();
}
