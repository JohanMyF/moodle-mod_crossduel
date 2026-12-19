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
 * Structure step to restore one Cross Duel activity.
 */
class restore_crossduel_activity_structure_step extends restore_activity_structure_step {
    /**
     * Define the structure to be restored.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [];

        $paths[] = new restore_path_element('crossduel', '/activity/crossduel');
        $paths[] = new restore_path_element('crossduel_word', '/activity/crossduel/words/word');
        $paths[] = new restore_path_element('crossduel_layoutslot', '/activity/crossduel/layoutslots/layoutslot');

        if ($this->get_setting_value('userinfo')) {
            $attempt = '/activity/crossduel/attempts/attempt';
            $game = '/activity/crossduel/games/game';
            $paths[] = new restore_path_element('crossduel_attempt', $attempt);
            $paths[] = new restore_path_element('crossduel_answer', $attempt . '/answers/answer');
            $paths[] = new restore_path_element('crossduel_game', $game);
            $paths[] = new restore_path_element('crossduel_move', $game . '/moves/move');
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process the main activity record.
     *
     * @param array $data
     * @return void
     */
    protected function process_crossduel($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;

        $data->course = $this->get_courseid();
        // Backups made before intelligent hints used the original reveal algorithm.
        $data->intelligenthints = (int)($data->intelligenthints ?? 0);

        $newitemid = $DB->insert_record('crossduel', $data);

        // This tells Moodle the new activity instance id.
        $this->apply_activity_instance($newitemid);

        // Store mapping in case anything ever needs it later.
        $this->set_mapping('crossduel', $oldid, $newitemid, true);
    }

    /**
     * Process one restored teacher-authored word row.
     *
     * @param array $data
     * @return void
     */
    protected function process_crossduel_word($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;

        $data->crossduelid = $this->get_new_parentid('crossduel');

        $newitemid = $DB->insert_record('crossduel_word', $data);
        $this->set_mapping('crossduel_word', $oldid, $newitemid, true);
    }

    /**
     * Process one restored approved layout slot.
     *
     * Important: wordid must be remapped to the restored crossduel_word record.
     *
     * @param array $data
     * @return void
     */
    protected function process_crossduel_layoutslot($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;

        $data->crossduelid = $this->get_new_parentid('crossduel');
        $data->wordid = $this->crossduel_reference('crossduel_word', (int)$data->wordid);

        $newitemid = $DB->insert_record('crossduel_layoutslot', $data);
        $this->set_mapping('crossduel_layoutslot', $oldid, $newitemid);
    }

    /**
     * Resolve a required reference without reusing identifiers from the source site.
     *
     * @param string $type Mapping name.
     * @param int $oldid Original identifier.
     * @return int
     */
    private function crossduel_reference(string $type, int $oldid): int {
        $newid = $this->get_mappingid($type, $oldid);
        if (!$newid) {
            throw new restore_step_exception('crossduel_missing_mapping', $type);
        }
        return (int)$newid;
    }

    /**
     * Restore a solo attempt for its mapped learner.
     *
     * @param array $data Attempt fields.
     */
    protected function process_crossduel_attempt($data): void {
        global $DB;
        $record = (object)$data;
        $oldid = $record->id;
        unset($record->id);
        $record->crossduelid = $this->get_new_parentid('crossduel');
        $record->userid = $this->crossduel_reference('user', (int)$record->userid);
        $newid = $DB->insert_record('crossduel_attempt', $record);
        $this->set_mapping('crossduel_attempt', $oldid, $newid);
    }

    /**
     * Link a saved response to the restored attempt and word.
     *
     * @param array $data Response fields.
     */
    protected function process_crossduel_answer($data): void {
        global $DB;
        $record = (object)$data;
        unset($record->id);
        $record->attemptid = $this->get_new_parentid('crossduel_attempt');
        $record->wordid = $this->crossduel_reference('crossduel_word', (int)$record->wordid);
        $DB->insert_record('crossduel_attempt_word', $record);
    }

    /**
     * Restore a partnership, including the solved word ids embedded in JSON.
     *
     * @param array $data Game fields.
     */
    protected function process_crossduel_game($data): void {
        global $DB;
        $record = (object)$data;
        $oldid = $record->id;
        unset($record->id);
        $record->crossduelid = $this->get_new_parentid('crossduel');
        foreach (['playera', 'playerb', 'horizontalplayer', 'verticalplayer', 'currentturn', 'lastplayer'] as $field) {
            $id = (int)$record->$field;
            $record->$field = $id ? $this->crossduel_reference('user', $id) : 0;
        }

        $solved = json_decode($record->solvedwordsjson ?: '[]', true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($solved)) {
            throw new restore_step_exception('crossduel_invalid_solved_words');
        }
        $mapped = [];
        foreach ($solved as $wordid) {
            $mapped[] = $this->crossduel_reference('crossduel_word', (int)$wordid);
        }
        sort($mapped, SORT_NUMERIC);
        $record->solvedwordsjson = json_encode($mapped, JSON_THROW_ON_ERROR);
        $newid = $DB->insert_record('crossduel_game', $record);
        $this->set_mapping('crossduel_game', $oldid, $newid);
    }

    /**
     * Restore one move under its new game.
     *
     * @param array $data Move fields.
     */
    protected function process_crossduel_move($data): void {
        global $DB;
        $record = (object)$data;
        unset($record->id);
        $record->gameid = $this->get_new_parentid('crossduel_game');
        $record->userid = $this->crossduel_reference('user', (int)$record->userid);
        $record->wordid = $this->crossduel_reference('crossduel_word', (int)$record->wordid);
        $DB->insert_record('crossduel_move', $record);
    }

    /**
     * Restore any related files after all data has been inserted.
     *
     * @return void
     */
    protected function after_execute() {
        $this->add_related_files('mod_crossduel', 'intro', null);
    }
}
