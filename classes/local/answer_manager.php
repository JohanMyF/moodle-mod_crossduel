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
 * Answer helper logic for mod_crossduel.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

use core_text;
use stdClass;

/**
 * Answer helper logic for Cross Duel.
 */
class answer_manager {
    /**
     * Convert the answer to uppercase and strip non-alphanumeric characters.
     *
     * @param string $answer
     * @return string
     */
    public static function normalize_answer(string $answer): string {
        $normalized = core_text::strtoupper(trim($answer));
        return preg_replace('/[^[:alnum:]]/u', '', $normalized);
    }

    /**
     * Show lengths without exposing letters. Spaces separate words and hyphens separate parts.
     *
     * @param string $word Original teacher spelling.
     * @return string Crossword enumeration.
     */
    public static function enumeration(string $word): string {
        $parts = preg_split('/([\s\p{Pd}]+)/u', trim($word), -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = '';
        $separator = '';
        foreach ($parts as $part) {
            $length = core_text::strlen(self::normalize_answer($part));
            if ($length > 0) {
                $result .= $separator . $length;
                $separator = '';
            } else if ($result !== '') {
                $separator = preg_match('/\p{Pd}/u', $part) ? '-' : ', ';
            }
        }
        return $result;
    }

    /**
     * Locate a word in the approved layout by identifier.
     *
     * @param array $layoutrows
     * @param int $wordid
     * @return stdClass|null
     */
    public static function find_target_row(array $layoutrows, int $wordid): ?stdClass {
        foreach ($layoutrows as $row) {
            if ((int)$row->wordid === $wordid) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Compare a submitted answer with the normalised target.
     *
     * @param string $submittedanswer
     * @param stdClass $targetrow
     * @return bool
     */
    public static function is_correct(string $submittedanswer, stdClass $targetrow): bool {
        return self::normalize_answer($submittedanswer) === (string)$targetrow->normalizedword;
    }
}
