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
 * Export progress for approved privacy contexts.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\privacy;

use core_privacy\local\request\transform;
use core_privacy\local\request\writer;

/**
 * Export progress for approved privacy contexts.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class progress_export {
    /**
     * Export one bounded set of activities.
     *
     * @param int $userid Data subject.
     * @param array $contexts Approved contexts.
     * @param array $contexttocrossduel Activity identifiers by context.
     */
    public static function export_batch(int $userid, array $contexts, array $contexttocrossduel): void {
        global $DB;
        $crossduelids = array_values(array_unique($contexttocrossduel));
        [$insql, $params] = $DB->get_in_or_equal($crossduelids, SQL_PARAMS_NAMED);

        $attempts = $DB->get_records_select(
            'crossduel_attempt',
            "crossduelid $insql AND userid = :userid",
            $params + ['userid' => $userid],
            'id ASC'
        );
        $attemptids = array_keys($attempts);

        $attemptwords = [];
        foreach (array_chunk($attemptids, 200) as $attemptbatch) {
            [$ainsql, $aparams] = $DB->get_in_or_equal($attemptbatch, SQL_PARAMS_NAMED);
            $attemptwords += $DB->get_records_select(
                'crossduel_attempt_word',
                "attemptid $ainsql",
                $aparams,
                'id ASC'
            );
        }

        $attemptwordmap = [];
        foreach ($attemptwords as $word) {
            $attemptwordmap[$word->attemptid][] = $word;
        }

        $games = $DB->get_records_select(
            'crossduel_game',
            "crossduelid $insql AND (playera = :userid1 OR playerb = :userid2)",
            $params + ['userid1' => $userid, 'userid2' => $userid],
            'id ASC'
        );
        $gameids = array_keys($games);

        $moves = [];
        foreach (array_chunk($gameids, 200) as $gamebatch) {
            [$ginsql, $gparams] = $DB->get_in_or_equal($gamebatch, SQL_PARAMS_NAMED);
            $moves += $DB->get_records_select(
                'crossduel_move',
                "gameid $ginsql AND userid = :userid",
                $gparams + ['userid' => $userid],
                'id ASC'
            );
        }

        $movemap = [];
        foreach ($moves as $move) {
            $movemap[$move->gameid][] = $move;
        }

        $presence = $DB->get_records_select(
            'crossduel_presence',
            "crossduelid $insql AND userid = :userid",
            $params + ['userid' => $userid]
        );
        $presencemap = [];
        foreach ($presence as $record) {
            $presencemap[$record->crossduelid] = $record;
        }

        foreach ($contexts as $contextid => $context) {
            $crossduelid = $contexttocrossduel[$contextid];

            $attemptexport = self::attempt_details((int)$crossduelid, $attempts, $attemptwordmap);

            $gameexport = self::game_details((int)$crossduelid, $games, $movemap, $userid);

            $presenceexport = null;
            if (!empty($presencemap[$crossduelid])) {
                $presenceexport = [
                    'lastseen' => transform::datetime($presencemap[$crossduelid]->lastseen),
                ];
            }

            $data = (object) [
                'attempts' => $attemptexport,
                'games' => $gameexport,
                'presence' => $presenceexport,
            ];

            writer::with_context($context)->export_data([], $data);
        }
    }

    /**
     * Format attempt data for one activity.
     *
     * @param int $crossduelid
     * @param array $attempts
     * @param array $attemptwordmap
     * @return array
     */
    private static function attempt_details($crossduelid, $attempts, $attemptwordmap): array {
        $attemptexport = [];
        foreach ($attempts as $attempt) {
            if ((int)$attempt->crossduelid !== (int)$crossduelid) {
                continue;
            }

            $attemptitem = [
                'historyslot' => (int)$attempt->historyslot,
                'solomark' => (float)$attempt->solomark,
                'status' => $attempt->status,
                'timecreated' => transform::datetime($attempt->timecreated),
                'timemodified' => transform::datetime($attempt->timemodified),
                'words' => [],
            ];

            if (!empty($attemptwordmap[$attempt->id])) {
                foreach ($attemptwordmap[$attempt->id] as $word) {
                    $attemptitem['words'][] = [
                        'wordid' => (int)$word->wordid,
                        'wrongcount' => (int)$word->wrongcount,
                        'issolved' => (int)$word->issolved,
                        'useranswer' => $word->useranswer,
                        'timeanswered' => transform::datetime($word->timeanswered),
                    ];
                }
            }

            $attemptexport[] = $attemptitem;
        }
        return $attemptexport;
    }

    /**
     * Format game data for one activity.
     *
     * @param int $crossduelid
     * @param array $games
     * @param array $movemap
     * @param int $userid
     * @return array
     */
    private static function game_details($crossduelid, $games, $movemap, $userid): array {
        $gameexport = [];
        foreach ($games as $game) {
            if ((int)$game->crossduelid !== (int)$crossduelid) {
                continue;
            }

            $role = (int)$game->playera === $userid ? 'playera' : 'playerb';

            $gameitem = [
                'gameid' => (int)$game->id,
                'leftboard' => (int)$game->{'left' . substr($role, -1)},
                'storedscore' => (float)$game->{$role . 'score'},
                'yourrole' => $role,
                'status' => $game->status,
                'timecreated' => transform::datetime($game->timecreated),
                'timemodified' => transform::datetime($game->timemodified),
                'lastmove' => $game->lastmove,
                'lastmovetime' => transform::datetime($game->lastmovetime),
                'movesmadebyyou' => [],
            ];

            if (!empty($movemap[$game->id])) {
                foreach ($movemap[$game->id] as $move) {
                    $gameitem['movesmadebyyou'][] = [
                        'wordid' => (int)$move->wordid,
                        'direction' => $move->direction,
                        'submittedanswer' => $move->submittedanswer,
                        'correct' => (int)$move->correct,
                        'pointsawarded' => (float)$move->pointsawarded,
                        'movesummary' => $move->movesummary,
                        'timecreated' => transform::datetime($move->timecreated),
                    ];
                }
            }

            $gameexport[] = $gameitem;
        }
        return $gameexport;
    }
}
