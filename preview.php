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
 * Preview and approve a crossword layout.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once(__DIR__ . '/lib.php');
require_once(__DIR__ . '/locallib.php');

$id = required_param('id', PARAM_INT); // Course module id.

$cm = get_coursemodule_from_id('crossduel', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$crossduel = $DB->get_record('crossduel', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/crossduel:addinstance', $context);

$PAGE->set_url('/mod/crossduel/preview.php', ['id' => $cm->id]);
$PAGE->set_context($context);
$PAGE->set_title(get_string('previewtitle', 'crossduel', format_string($crossduel->name)));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

$locked = crossduel_has_history((int)$crossduel->id);

$entries = crossduel_preview_parse_wordlist((string)$crossduel->wordlist);
$layoutresult = crossduel_generate_draft_layout($entries);
$matrix = crossduel_build_render_matrix($layoutresult);

$approvalmessage = '';
$approvalsuccess = false;

/*
 * -------------------------------------------------------------
 * Handle teacher approval
 * -------------------------------------------------------------
 */
$testlayout = optional_param('testlayout', '', PARAM_TEXT) !== '';
$approve = optional_param('approvelayout', '', PARAM_TEXT) !== '';
if (data_submitted() && ($testlayout || $approve)) {
    require_sesskey();

    if ($locked) {
        $approvalmessage = get_string('ruleslocked', 'crossduel');
    } else if (empty($layoutresult['placed'])) {
        $approvalmessage = get_string('nodraft', 'crossduel');
    } else {
        try {
            crossduel_preview_save_approved_layout($crossduel, $layoutresult);

            // Refresh the main activity record after saving approval.
            $crossduel = $DB->get_record('crossduel', ['id' => $crossduel->id], '*', MUST_EXIST);

            $approvalsuccess = true;
            $approvalmessage = get_string('draftapproved', 'crossduel');
        } catch (Exception $e) {
            $approvalmessage = $e->getMessage();
        }
    }
}

/*
 * -------------------------------------------------------------
 * Simple preview styles
 * -------------------------------------------------------------
 */

if ($approvalsuccess && $testlayout) {
    $testurl = new moodle_url('/mod/crossduel/rehearsal.php', ['id' => $cm->id]);
    redirect($testurl, $approvalmessage, null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($approvalsuccess && has_capability('mod/crossduel:play', $context)) {
    $lobbyurl = new moodle_url('/mod/crossduel/view.php', ['id' => $cm->id, 'showplayers' => 1]);
    redirect($lobbyurl, $approvalmessage, null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();

echo $OUTPUT->heading(get_string('previewheading', 'crossduel'));

if ($approvalmessage !== '') {
    if ($approvalsuccess) {
        echo $OUTPUT->notification($approvalmessage, 'success');
    } else {
        echo $OUTPUT->notification($approvalmessage, 'warning');
    }
}

/*
 * -------------------------------------------------------------
 * Introductory explanation
 * -------------------------------------------------------------
 */
echo $OUTPUT->box(
    html_writer::tag('p', get_string('previewintro1', 'crossduel')) .
    html_writer::tag('p', get_string('previewintro2', 'crossduel')),
    'generalbox'
);

/*
 * -------------------------------------------------------------
 * Activity summary
 * -------------------------------------------------------------
 */
$summaryitems = [];
$summaryitems[] = html_writer::tag('li', get_string('activityname_label', 'crossduel', s($crossduel->name)));
$summaryitems[] = html_writer::tag('li', get_string('entriesfound', 'crossduel', count($entries)));
$summaryitems[] = html_writer::tag('li', get_string('placedcount', 'crossduel', count($layoutresult['placed'])));
$summaryitems[] = html_writer::tag('li', get_string('skippedcount', 'crossduel', count($layoutresult['skipped'])));
$summaryitems[] = html_writer::tag('li', get_string('revealpercent_label', 'crossduel', s($crossduel->revealpercent)));
$summaryitems[] = html_writer::tag('li', get_string('passpercent_label', 'crossduel', s($crossduel->passpercentage)));
$summaryitems[] = html_writer::tag(
    'li',
    get_string(
        'layoutapproved_label',
        'crossduel',
        $crossduel->layoutapproved ? get_string('yes', 'crossduel') : get_string('no', 'crossduel')
    )
);

echo $OUTPUT->box(
    html_writer::tag('h3', get_string('activitysummary', 'crossduel')) .
    html_writer::tag('ul', implode('', $summaryitems)),
    'generalbox'
);

/*
 * -------------------------------------------------------------
 * Warnings
 * -------------------------------------------------------------
 */
if (!empty($layoutresult['warnings'])) {
    foreach ($layoutresult['warnings'] as $warning) {
        echo $OUTPUT->notification($warning, 'warning');
    }
}

/*
 * -------------------------------------------------------------
 * Placed words
 * -------------------------------------------------------------
 */
echo html_writer::start_div('crossduel-preview-card');
echo $OUTPUT->heading(get_string('placedwords', 'crossduel'), 3);

if (empty($layoutresult['placed'])) {
    echo html_writer::tag('p', get_string('noplaced', 'crossduel'), ['class' => 'crossduel-preview-note']);
} else {
    $table = new html_table();
    $table->head = [
        get_string('columnline', 'crossduel'),
        get_string('columnword', 'crossduel'),
        get_string('columnnormalized', 'crossduel'),
        get_string('columndirection', 'crossduel'),
        get_string('columnstartrow', 'crossduel'),
        get_string('columnstartcol', 'crossduel'),
        get_string('columnlength', 'crossduel'),
        get_string('columnclue', 'crossduel'),
    ];
    $table->attributes['class'] = 'generaltable';

    $table->data = [];

    foreach ($layoutresult['placed'] as $placed) {
        $directionlabel = ($placed['direction'] === 'H')
            ? get_string('direction_horizontal', 'crossduel')
            : get_string('direction_vertical', 'crossduel');

        $table->data[] = [
            $placed['line'],
            s($placed['word']),
            s($placed['normalized']),
            html_writer::tag('span', $directionlabel, ['class' => 'crossduel-direction-pill']),
            $placed['startrow'],
            $placed['startcol'],
            $placed['length'],
            s(\mod_crossduel\local\clue_display::plain($placed['clue'], $context)),
        ];
    }

    echo html_writer::table($table);
}
echo html_writer::end_div();

/*
 * -------------------------------------------------------------
 * Skipped words
 * -------------------------------------------------------------
 */
echo html_writer::start_div('crossduel-preview-card');
echo $OUTPUT->heading(get_string('skippedwords', 'crossduel'), 3);

if (empty($layoutresult['skipped'])) {
    echo html_writer::tag('p', get_string('noskipped', 'crossduel'), ['class' => 'crossduel-preview-note']);
} else {
    $table = new html_table();
    $table->head = [
        get_string('columnline', 'crossduel'),
        get_string('columnword', 'crossduel'),
        get_string('columnnormalized', 'crossduel'),
        get_string('columnlength', 'crossduel'),
        get_string('columnclue', 'crossduel'),
        get_string('columnstatus', 'crossduel'),
    ];
    $table->attributes['class'] = 'generaltable';

    $table->data = [];

    foreach ($layoutresult['skipped'] as $skipped) {
        $table->data[] = [
            $skipped['line'],
            s($skipped['word']),
            s($skipped['normalized']),
            $skipped['length'],
            s(\mod_crossduel\local\clue_display::plain($skipped['clue'], $context)),
            html_writer::tag('span', get_string('skipped', 'crossduel'), ['class' => 'crossduel-skipped-pill']),
        ];
    }

    echo html_writer::table($table);
}
echo html_writer::end_div();

/*
 * -------------------------------------------------------------
 * Draft grid
 * -------------------------------------------------------------
 */
echo html_writer::start_div('crossduel-preview-card');
echo $OUTPUT->heading(get_string('draftgrid', 'crossduel'), 3);

if (empty($matrix['rows'])) {
    echo html_writer::tag('p', get_string('nogrid', 'crossduel'), ['class' => 'crossduel-preview-note']);
} else {
    echo html_writer::tag('p', get_string('gridnote', 'crossduel'), ['class' => 'crossduel-preview-note']);

    echo html_writer::start_tag('table', ['class' => 'crossduel-preview-grid']);

    foreach ($matrix['rows'] as $rowcells) {
        echo html_writer::start_tag('tr');

        foreach ($rowcells as $cell) {
            if ($cell === '') {
                echo html_writer::tag('td', '', ['class' => 'crossduel-empty']);
            } else {
                echo html_writer::tag('td', s($cell), ['class' => 'crossduel-filled']);
            }
        }

        echo html_writer::end_tag('tr');
    }

    echo html_writer::end_tag('table');
}
echo html_writer::end_div();

/*
 * -------------------------------------------------------------
 * Action area
 * -------------------------------------------------------------
 */
$viewurl = new moodle_url('/mod/crossduel/view.php', ['id' => $cm->id]);
$editurl = new moodle_url('/course/modedit.php', ['update' => $cm->id, 'return' => 1]);

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('nextstep', 'crossduel'));
echo html_writer::tag('p', get_string('nextstepdesc', 'crossduel'));

echo html_writer::start_div('crossduel-action-row');

echo html_writer::link($editurl, get_string('editsettings', 'crossduel'), ['class' => 'btn btn-secondary']);
echo html_writer::link($viewurl, get_string('backtoactivity', 'crossduel'), ['class' => 'btn btn-secondary']);

if ($crossduel->layoutapproved) {
    $retryurl = new moodle_url('/mod/crossduel/rehearsal.php', ['id' => $cm->id]);
    echo html_writer::link($retryurl, get_string('testapproved', 'crossduel'), ['class' => 'btn btn-secondary']);
}

if (!$locked && !empty($layoutresult['placed'])) {
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $PAGE->url->out(false),
        'style' => 'display:inline;',
    ]);

    echo html_writer::empty_tag('input', [
        'type' => 'hidden',
        'name' => 'sesskey',
        'value' => sesskey(),
    ]);

    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'name' => 'testlayout',
        'value' => get_string('approvetest', 'crossduel'),
        'class' => 'btn btn-primary',
    ]);

    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'name' => 'approvelayout',
        'value' => has_capability('mod/crossduel:play', $context)
            ? get_string('approveandplay', 'crossduel')
            : get_string('approve_layout', 'crossduel'),
        'class' => 'btn btn-secondary',
    ]);

    echo html_writer::end_tag('form');
}

echo html_writer::end_div();
echo $OUTPUT->box_end();

echo $OUTPUT->footer();
