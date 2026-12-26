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
 * Check an approved board without creating a learner record.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_crossduel\local\answer_manager;
use mod_crossduel\local\puzzle_manager;

require('../../config.php');

$id = required_param('id', PARAM_INT);
$cm = get_coursemodule_from_id('crossduel', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, true, $cm);
$context = context_module::instance($id);
require_capability('mod/crossduel:addinstance', $context);
$activity = $DB->get_record('crossduel', ['id' => $cm->instance], '*', MUST_EXIST);
$previewurl = new moodle_url('/mod/crossduel/preview.php', ['id' => $id]);
$url = new moodle_url('/mod/crossduel/rehearsal.php', ['id' => $id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(get_string('testapproved', 'crossduel'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$rows = puzzle_manager::get_approved_layout_rows((int)$activity->id);
if (!$activity->layoutapproved || !$rows) {
    redirect($previewurl, get_string('layoutnotapproved', 'crossduel'));
}

$answers = [];
if (data_submitted()) {
    require_sesskey();
    $answers = optional_param_array('trial', [], PARAM_TEXT);
}
$solved = [];
$fields = [];
foreach (puzzle_manager::get_display_rows($rows) as $row) {
    $key = (int)$row->wordid;
    $value = is_string($answers[$key] ?? null) ? trim($answers[$key]) : '';
    $feedback = '';
    if ($value !== '') {
        $feedback = get_string('incorrect_answer', 'crossduel');
        if (answer_manager::is_correct($value, $row)) {
            $solved[$key] = true;
            $feedback = get_string('testcorrect', 'crossduel');
        }
    }
    $direction = get_string($row->direction === 'H' ? 'across' : 'down', 'crossduel');
    $length = answer_manager::enumeration($row->rawword);
    $fields[] = [
        'key' => $key,
        'label' => "{$row->cluenumber} {$direction} ({$length}) — " .
            \mod_crossduel\local\clue_display::plain($row->cluetext, $context),
        'answer' => $value,
        'feedback' => $feedback,
    ];
}
$matrix = puzzle_manager::build_matrix(
    puzzle_manager::build_grid($rows),
    puzzle_manager::get_bounds($rows),
    puzzle_manager::get_activity_hints($activity, $rows, $solved),
    puzzle_manager::get_startcell_numbers($rows)
);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('testapproved', 'crossduel'));
echo $OUTPUT->render_from_template('mod_crossduel/puzzle_board', [
    'matrix' => $matrix,
    'hasmatrix' => true,
    'boardnote' => get_string('testinfo', 'crossduel'),
]);
echo $OUTPUT->render_from_template('mod_crossduel/rehearsal', [
    'fields' => $fields,
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'preview' => $previewurl->out(false),
]);
if (has_capability('mod/crossduel:play', $context)) {
    $lobby = new moodle_url('/mod/crossduel/view.php', ['id' => $id, 'showplayers' => 1]);
    echo html_writer::link($lobby, get_string('testlobby', 'crossduel'), ['class' => 'btn btn-secondary']);
}
echo $OUTPUT->footer();
