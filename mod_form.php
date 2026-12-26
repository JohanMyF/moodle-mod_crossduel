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
 * Activity settings form for mod_crossduel.
 *
 * @package    mod_crossduel
 * @copyright  Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once(__DIR__ . '/lib.php');

/**
 * Activity settings form for Cross Duel.
 */
class mod_crossduel_mod_form extends moodleform_mod {
    /**
     * Defines the form.
     *
     * @return void
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $this->standard_intro_elements();

        $mform->addElement('header', 'crossduelsettings', get_string('crossduelsettings', 'crossduel'));

        $instructions = implode("\n", [
            get_string('instructions_line1', 'crossduel'),
            get_string('instructions_line2', 'crossduel'),
            '',
            get_string('instructions_examples', 'crossduel'),
            get_string('instructions_example1', 'crossduel'),
            get_string('instructions_example2', 'crossduel'),
            get_string('instructions_example3', 'crossduel'),
            '',
            get_string('instructions_rules', 'crossduel'),
            get_string('instructions_rule1', 'crossduel'),
            get_string('instructions_rule2', 'crossduel'),
            get_string('instructions_rule3', 'crossduel'),
            get_string('instructions_rule4', 'crossduel'),
            get_string('instructions_rule5', 'crossduel'),
            get_string('instructions_rule6', 'crossduel'),
        ]);

        $mform->addElement(
            'static',
            'crossduelinstructions',
            get_string('crossduelinstructions', 'crossduel'),
            html_writer::div(nl2br(s($instructions)), 'crossduel-form-instructions')
        );

        $mform->addElement(
            'textarea',
            'wordlist',
            get_string('wordlist', 'crossduel'),
            ['rows' => 16, 'cols' => 80]
        );
        $mform->setType('wordlist', PARAM_RAW);

        $mform->addElement(
            'text',
            'revealpercent',
            get_string('revealpercent', 'crossduel'),
            ['size' => '6']
        );
        $mform->setType('revealpercent', PARAM_FLOAT);
        $mform->setDefault('revealpercent', 10);

        $mform->addElement(
            'static',
            'revealpercenthelp',
            '',
            get_string('revealpercenthelptext', 'crossduel')
        );

        $this->add_invitation_fields();
        $this->add_replay_fields();
        $this->add_scoring_fields();

        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        if (!empty($this->current->instance) && crossduel_has_history((int)$this->current->instance)) {
            $locked = ['wordlist', 'wordpenalty', 'sharedpenalty', 'revealpercent', 'passpercentage', 'grade'];
            foreach (array_merge($locked, ['allowreplay', 'useaverage']) as $field) {
                if ($mform->elementExists($field)) {
                    $mform->freeze($field);
                }
            }
            $mform->addElement('static', 'lockednotice', '', get_string('ruleslocked', 'crossduel'));
        }
        $this->add_action_buttons();
    }

    /**
     * Configure who may be invited and when solo progress prevents pairing.
     */
    private function add_invitation_fields(): void {
        $mform = $this->_form;
        $mform->addElement(
            'text',
            'passpercentage',
            get_string('passpercentage', 'crossduel'),
            ['size' => '6']
        );
        $mform->setType('passpercentage', PARAM_FLOAT);
        $mform->setDefault('passpercentage', 60);

        $mform->addElement(
            'static',
            'passpercentagehelp',
            '',
            get_string('passpercentagehelptext', 'crossduel')
        );

        $mform->addElement('select', 'invitescope', get_string('invitescope', 'crossduel'), [
            0 => get_string('scopeactivity', 'crossduel'),
            1 => get_string('scopesection', 'crossduel'),
            2 => get_string('scopecourse', 'crossduel'),
        ]);
        $mform->setDefault('invitescope', 0);
        $mform->addElement('static', 'scopehelp', '', get_string('scopehelp', 'crossduel'));
    }

    /**
     * Keep a single attempt by default and offer two methods for repeat play.
     */
    private function add_replay_fields(): void {
        $mform = $this->_form;
        $mform->addElement('advcheckbox', 'allowreplay', get_string('allowreplay', 'crossduel'));
        $mform->setDefault('allowreplay', 0);
        $mform->addElement('select', 'useaverage', get_string('replaymethod', 'crossduel'), [
            0 => get_string('replayhighest', 'crossduel'),
            1 => get_string('replayaverage', 'crossduel'),
        ]);
        $mform->setDefault('useaverage', 0);
        $mform->hideIf('useaverage', 'allowreplay', 'notchecked');
        $mform->addElement('static', 'replayhelp', '', get_string('replayhelp', 'crossduel'));
    }

    /**
     * Explain the per-word penalty and identify whose marks it affects.
     */
    private function add_scoring_fields(): void {
        $mform = $this->_form;
        $mform->addElement('text', 'wordpenalty', get_string('wordpenalty', 'crossduel'), ['size' => 8]);
        $mform->setType('wordpenalty', PARAM_RAW_TRIMMED);
        $mform->setDefault('wordpenalty', '0');
        $mform->addElement('static', 'penaltyexample', '', get_string('penaltyexample', 'crossduel'));
        $mform->addElement('select', 'sharedpenalty', get_string('sharedpenalty', 'crossduel'), [
            0 => get_string('penaltyindividual', 'crossduel'),
            1 => get_string('penaltyboth', 'crossduel'),
        ]);
        $mform->setDefault('sharedpenalty', 0);
        $mform->addElement('static', 'penaltyhelp', '', get_string('penaltyhelp', 'crossduel'));
    }

    /**
     * Validate submitted form data.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (!empty($this->current->instance) && crossduel_has_history((int)$this->current->instance)) {
            return $errors;
        }
        $rawtext = trim((string)($data['wordlist'] ?? ''));

        $problem = $this->check_words($rawtext);
        if ($problem !== '') {
            $errors['wordlist'] = get_string($problem, 'crossduel');
        }

        if (!\mod_crossduel\local\scoring::valid($data['wordpenalty'] ?? '0')) {
            $errors['wordpenalty'] = get_string('penaltyinvalid', 'crossduel');
        }
        $ranges = ['revealpercent' => [0, 50], 'passpercentage' => [0, 100]];
        foreach ($ranges as $field => [$min, $max]) {
            $value = $data[$field] ?? null;
            if (!is_numeric($value) || $value < $min || $value > $max) {
                $errors[$field] = get_string($field . 'validation', 'crossduel');
            }
        }

        return $errors;
    }

    /**
     * Check the number and structure of word and clue pairs.
     *
     * @param string $text Submitted word list.
     * @return string Language key or an empty string.
     */
    private function check_words(string $text): string {
        $lines = preg_split('/\R/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $count = 0;
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (!preg_match('/^\s*[^|\s][^|]*\|\s*[^|\s][^|]*$/u', $line)) {
                return 'invalidwordformat';
            }
            $count++;
        }
        if (!$count) {
            return 'nowords';
        }
        return $count > 50 ? 'toomanywords' : '';
    }
}
