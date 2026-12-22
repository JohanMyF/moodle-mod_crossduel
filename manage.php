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
 * List unfinished games and allow authorised teachers to release a partnership.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT); // Course module id.

$cm = get_coursemodule_from_id('crossduel', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$crossduel = $DB->get_record('crossduel', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('moodle/course:manageactivities', $context);

$PAGE->set_url('/mod/crossduel/manage.php', ['id' => $cm->id]);
$PAGE->set_context($context);
$PAGE->set_title(get_string('managegames', 'crossduel'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

if (groups_get_activity_groupmode($cm) == SEPARATEGROUPS) {
    require_capability('moodle/site:accessallgroups', $context);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && optional_param('releasegame', 0, PARAM_BOOL)) {
    require_sesskey();
    $gameid = required_param('gameid', PARAM_INT);
    $expected = required_param('expectedstatus', PARAM_ALPHA);
    if (optional_param('confirmend', 0, PARAM_BOOL)) {
        $closed = \mod_crossduel\local\game_control::release_by_teacher($cm, $gameid, $expected);
        if ($closed) {
            redirect($PAGE->url, get_string('gamereleased', 'crossduel'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    }
    redirect($PAGE->url, get_string('gamechanged', 'crossduel'), null, \core\output\notification::NOTIFY_WARNING);
}

$page = max(0, optional_param('page', 0, PARAM_INT));
$filter = 'crossduelid = ? AND (status = ? OR (status = ? AND timecreated > ?))';
$params = [$cm->instance, 'active', 'invited', \mod_crossduel\local\game_control::cutoff()];
$count = $DB->count_records_select('crossduel_game', $filter, $params);
$limit = 25;
$page = min($page, max(0, (int)ceil($count / $limit) - 1));
$games = $DB->get_records_select(
    'crossduel_game',
    $filter,
    $params,
    'timemodified ASC, id ASC',
    'id, playera, playerb, status, timemodified',
    $page * $limit,
    $limit
);
$players = array_unique(array_merge(array_column($games, 'playera'), array_column($games, 'playerb')));
$fields = 'id,' . implode(',', \core_user\fields::for_name()->get_required_fields());
$users = $players ? $DB->get_records_list('user', 'id', $players, '', $fields) : [];
$names = [];
foreach ($users as $user) {
    $names[$user->id] = fullname($user, has_capability('moodle/site:viewfullnames', $context));
}
$rows = [];
$unknown = get_string('unknownlearner', 'crossduel');
foreach ($games as $game) {
    $rows[] = [
        'gameid' => $game->id,
        'playera' => $names[$game->playera] ?? $unknown,
        'playerb' => $names[$game->playerb] ?? $unknown,
        'state' => $game->status,
        'label' => get_string($game->status === 'active' ? 'ongoinggame' : 'pendingoffer', 'crossduel'),
        'updated' => userdate($game->timemodified),
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managegames', 'crossduel'));
echo html_writer::link(new moodle_url('/mod/crossduel/view.php', ['id' => $id]), format_string($crossduel->name));
echo $OUTPUT->render_from_template('mod_crossduel/release_game', [
    'actionurl' => $PAGE->url->out(false),
    'sesskey' => sesskey(),
    'games' => $rows,
]);
echo $OUTPUT->paging_bar($count, $page, $limit, $PAGE->url);
echo $OUTPUT->footer();
