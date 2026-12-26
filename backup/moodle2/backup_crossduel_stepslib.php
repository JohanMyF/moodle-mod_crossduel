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
 * CrossDuel backup and restore definitions.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Structure step to back up one Cross Duel activity.
 */
class backup_crossduel_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define the structure of the backup data for this activity.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        // Main activity element.
        $crossduel = new backup_nested_element('crossduel', ['id'], [
            'name',
            'intro',
            'introformat',
            'wordlist',
            'revealpercent',
            'intelligenthints',
            'passpercentage',
            'wordpenalty',
            'sharedpenalty',
            'grade',
            'allowreplay',
            'useaverage',
            'invitescope',
            'layoutapproved',
            'timecreated',
            'timemodified',
        ]);

        // Teacher-authored parsed words.
        $words = new backup_nested_element('words');
        $word = new backup_nested_element('word', ['id'], [
            'rawword',
            'normalizedword',
            'cluetext',
            'wordlength',
            'sortorder',
            'enabled',
        ]);

        // Approved puzzle layout.
        $layoutslots = new backup_nested_element('layoutslots');
        $layoutslot = new backup_nested_element('layoutslot', ['id'], [
            'wordid',
            'direction',
            'startrow',
            'startcol',
            'cluenumber',
            'placementorder',
            'isactive',
        ]);

        // Build the tree.
        $crossduel->add_child($words);
        $words->add_child($word);

        $crossduel->add_child($layoutslots);
        $layoutslots->add_child($layoutslot);

        // Data sources.
        $crossduel->set_source_table('crossduel', ['id' => backup::VAR_ACTIVITYID]);
        $word->set_source_table('crossduel_word', ['crossduelid' => backup::VAR_PARENTID]);
        $layoutslot->set_source_table('crossduel_layoutslot', ['crossduelid' => backup::VAR_PARENTID]);

        // Add history only when Moodle includes this activity's user data.
        if ($this->get_setting_value('userinfo')) {
            $this->add_player_history($crossduel);
        }

        // Related files for the intro editor.
        $crossduel->annotate_files('mod_crossduel', 'intro', null);

        return $this->prepare_activity_structure($crossduel);
    }

    /**
     * Include solo answers, games and moves when user data is requested.
     *
     * @param backup_nested_element $crossduel Parent activity.
     */
    private function add_player_history(backup_nested_element $crossduel): void {
        $attempts = new backup_nested_element('attempts');
        $attempt = new backup_nested_element('attempt', ['id'], [
            'userid', 'historyslot', 'solomark', 'status', 'timecreated', 'timemodified',
        ]);
        $answers = new backup_nested_element('answers');
        $answer = new backup_nested_element('answer', ['id'], [
            'wordid', 'issolved', 'wrongcount', 'useranswer', 'timeanswered',
        ]);
        $games = new backup_nested_element('games');
        $game = new backup_nested_element('game', ['id'], [
            'playera', 'playerb', 'horizontalplayer', 'verticalplayer', 'currentturn',
            'status', 'boardstatejson', 'revealedcellsjson', 'solvedwordsjson',
            'playerascore', 'playerbscore', 'lefta', 'leftb', 'lastmove', 'lastplayer', 'lastmovetime',
            'timecreated', 'timemodified',
        ]);
        $moves = new backup_nested_element('moves');
        $move = new backup_nested_element('move', ['id'], [
            'userid', 'wordid', 'direction', 'submittedanswer', 'correct',
            'pointsawarded', 'movesummary', 'timecreated',
        ]);

        $crossduel->add_child($attempts);
        $attempts->add_child($attempt);
        $attempt->add_child($answers);
        $answers->add_child($answer);
        $crossduel->add_child($games);
        $games->add_child($game);
        $game->add_child($moves);
        $moves->add_child($move);

        $attempt->set_source_table('crossduel_attempt', ['crossduelid' => backup::VAR_ACTIVITYID], 'id ASC');
        $answer->set_source_table('crossduel_attempt_word', ['attemptid' => backup::VAR_PARENTID], 'id ASC');
        $game->set_source_table('crossduel_game', ['crossduelid' => backup::VAR_ACTIVITYID], 'id ASC');
        $move->set_source_table('crossduel_move', ['gameid' => backup::VAR_PARENTID], 'id ASC');
        $attempt->annotate_ids('user', 'userid');
        $move->annotate_ids('user', 'userid');
        foreach (['playera', 'playerb', 'horizontalplayer', 'verticalplayer', 'currentturn', 'lastplayer'] as $field) {
            $game->annotate_ids('user', $field);
        }
    }
}
