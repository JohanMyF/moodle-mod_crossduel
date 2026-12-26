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
 * Display and control a Cross Duel activity instance.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_crossduel\local\answer_feedback;
use mod_crossduel\local\answer_manager;
use mod_crossduel\local\replay_grades;
use mod_crossduel\local\replay_manager;
use mod_crossduel\local\attempt_manager;
use mod_crossduel\local\game_control;
use mod_crossduel\local\multiplayer_manager;
use mod_crossduel\local\invitation_policy;
use mod_crossduel\local\presence_manager;
use mod_crossduel\local\puzzle_manager;

require('../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->libdir . '/completionlib.php');

$id = required_param('id', PARAM_INT); // Course module id.

$cm = get_coursemodule_from_id('crossduel', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$crossduel = $DB->get_record('crossduel', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/crossduel:play', $context);

if (!empty($crossduel->layoutapproved)) {
    presence_manager::touch_presence((int)$crossduel->id, (int)$USER->id);
}

$PAGE->set_url('/mod/crossduel/view.php', ['id' => $cm->id]);
$PAGE->set_context($context);
$PAGE->set_title(format_string($crossduel->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');


$crossduelviewurl = new moodle_url('/mod/crossduel/view.php', ['id' => $cm->id]);
$completion = new completion_info($course);
    $completion->set_module_viewed($cm);

    $event = \mod_crossduel\event\course_module_viewed::create([
        'objectid' => $crossduel->id,
        'context' => $context,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('course_modules', $cm);
    $event->add_record_snapshot('crossduel', $crossduel);
    $event->trigger();

    /*
    * -------------------------------------------------------------
    * Multiplayer actions and state
    * -------------------------------------------------------------
    */
    $scope = invitation_policy::scope($crossduel, $context, (int)$USER->id);
    $multiplayermessage = '';
    $multiplayerok = false;
    $currentmultiplayergame = multiplayer_manager::get_user_current_game((int)$crossduel->id, (int)$USER->id);

    if (data_submitted()) {
        if (optional_param('replayattempt', 0, PARAM_INT)) {
            require_sesskey();
            $started = replay_manager::restart(
                $crossduel,
                (int)$USER->id,
                required_param('replayattempt', PARAM_INT),
                required_param('replaygame', PARAM_INT)
            );
            $destination = new moodle_url('/mod/crossduel/view.php', ['id' => $cm->id, 'showplayers' => 1]);
            redirect($destination, get_string($started ? 'replaystarted' : 'replaydenied', 'crossduel'));
        }
        if (optional_param('releasegame', 0, PARAM_BOOL)) {
            require_sesskey();
            $gameid = required_param('gameid', PARAM_INT);
            $expected = required_param('expectedstatus', PARAM_ALPHA);
            if ($expected === 'active' && !optional_param('confirmend', 0, PARAM_BOOL)) {
                redirect($crossduelviewurl, get_string('confirmend', 'crossduel'), null, \core\output\notification::NOTIFY_WARNING);
            }
            game_control::release($cm, $gameid, $expected);
            redirect($crossduelviewurl);
        }
        if (optional_param('inviteplayer', '', PARAM_TEXT) !== '') {
            require_sesskey();

            if (!empty($crossduel->invitescope) && invitation_policy::limited($crossduel->id, $USER->id)) {
                redirect($crossduelviewurl, get_string('scopelimit', 'crossduel'));
            }
            $inviteuserid = required_param('inviteuserid', PARAM_INT);

            if ($currentmultiplayergame) {
                redirect(
                    $crossduelviewurl,
                    get_string('err_active_or_pending', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_WARNING,
                );
            } else {
                $availableusers = presence_manager::get_available_multiplayer_partners(
                    $crossduel,
                    $course,
                    $context,
                    (int)$USER->id,
                );
                $availableids = array_map(function ($u) {
                    return (int)$u->id;
                }, $availableusers);

                if (
                    !in_array($inviteuserid, $availableids, true) ||
                    !game_control::eligible($context, (int)$USER->id, $inviteuserid, $scope)
                ) {
                    redirect(
                        $crossduelviewurl,
                        get_string('err_learner_not_available', 'crossduel'),
                        null,
                        \core\output\notification::NOTIFY_WARNING,
                    );
                } else {
                    $sent = multiplayer_manager::create_invitation($crossduel, (int)$USER->id, $inviteuserid);
                    if (!$sent) {
                        redirect(
                            $crossduelviewurl,
                            get_string('err_learner_not_available', 'crossduel'),
                            null,
                            \core\output\notification::NOTIFY_WARNING,
                        );
                    }
                    if ($scope) {
                        $notified = invitation_policy::notify($cm, $inviteuserid);
                        $notice = get_string($notified ? 'scopesent' : 'scopenoticefailed', 'crossduel');
                        redirect($crossduelviewurl, $notice);
                    }
                    redirect(
                        $crossduelviewurl,
                        get_string('invitation_sent_success', 'crossduel'),
                        null,
                        \core\output\notification::NOTIFY_SUCCESS,
                    );
                }
            }
        }

        if (optional_param('acceptinvite', '', PARAM_TEXT) !== '') {
            require_sesskey();

            $acceptgameid = required_param('gameid', PARAM_INT);
            $game = $DB->get_record('crossduel_game', ['id' => $acceptgameid], '*', IGNORE_MISSING);

            if (
                !$game ||
                (int)$game->crossduelid !== (int)$crossduel->id ||
                (int)$game->playerb !== (int)$USER->id
            ) {
                redirect(
                    $crossduelviewurl,
                    get_string('err_invitation_unavailable', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_WARNING,
                );
            } else if ($game->status === 'active') {
                // A stale second click or refresh after activation should not be treated as an error.
                redirect(
                    $crossduelviewurl,
                    get_string('mp_already_active', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS,
                );
            } else if ($game->status !== 'invited') {
                redirect(
                    $crossduelviewurl,
                    get_string('err_invitation_unavailable', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_WARNING,
                );
            } else if ($currentmultiplayergame && (int)$currentmultiplayergame->id !== (int)$game->id) {
                redirect(
                    $crossduelviewurl,
                    get_string('err_another_active_or_pending', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_WARNING,
                );
            } else {
                $respond = static function (stdClass $fresh) use ($context, $USER, $crossduel): bool {
                    if ((int)$fresh->playerb !== (int)$USER->id) {
                        return false;
                    }
                    $range = (int)($crossduel->invitescope ?? 0);
                    if (!game_control::eligible($context, (int)$fresh->playera, (int)$fresh->playerb, $range)) {
                        return false;
                    }
                    foreach ([$fresh->playera, $fresh->playerb] as $player) {
                        if (presence_manager::user_has_passed_activity($crossduel, (int)$player)) {
                            return false;
                        }
                    }
                    multiplayer_manager::accept_invitation($fresh);
                    return true;
                };
                if (!game_control::change((int)$crossduel->id, (int)$game->id, 'invited', $respond)) {
                    redirect($crossduelviewurl, get_string('err_invitation_unavailable', 'crossduel'));
                }
                redirect(
                    $crossduelviewurl,
                    get_string('invitation_accepted_active', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS,
                );
            }
        }

        if (optional_param('declineinvite', '', PARAM_TEXT) !== '') {
            require_sesskey();

            $declinegameid = required_param('gameid', PARAM_INT);
            $game = $DB->get_record('crossduel_game', ['id' => $declinegameid], '*', IGNORE_MISSING);

            if (
                !$game ||
                (int)$game->crossduelid !== (int)$crossduel->id ||
                (int)$game->playerb !== (int)$USER->id
            ) {
                redirect(
                    $crossduelviewurl,
                    get_string('err_invitation_unavailable', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_WARNING,
                );
            } else if ($game->status === 'declined') {
                redirect(
                    $crossduelviewurl,
                    get_string('invitation_already_declined', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS,
                );
            } else if ($game->status === 'active') {
                redirect(
                    $crossduelviewurl,
                    get_string('mp_already_active', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS,
                );
            } else if ($game->status !== 'invited') {
                redirect(
                    $crossduelviewurl,
                    get_string('err_invitation_unavailable', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_WARNING,
                );
            } else {
                $respond = static function (stdClass $fresh) use ($USER): bool {
                    if ((int)$fresh->playerb !== (int)$USER->id) {
                        return false;
                    }
                    multiplayer_manager::decline_invitation($fresh);
                    return true;
                };
                if (!game_control::change((int)$crossduel->id, (int)$game->id, 'invited', $respond)) {
                    redirect($crossduelviewurl, get_string('err_invitation_unavailable', 'crossduel'));
                }
                redirect(
                    $crossduelviewurl,
                    get_string('invitation_declined', 'crossduel'),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS,
                );
            }
        }
    }

    $incominginvites = multiplayer_manager::get_incoming_invites((int)$crossduel->id, (int)$USER->id);
    $availablepartners = [];

    if (!$currentmultiplayergame) {
        $availablepartners = presence_manager::get_available_multiplayer_partners($crossduel, $course, $context, (int)$USER->id);
    }

    if (data_submitted() && optional_param('submitmultiplayeranswer', '', PARAM_TEXT) !== '') {
        require_sesskey();

        $currentmultiplayergame = multiplayer_manager::get_user_current_game((int)$crossduel->id, (int)$USER->id);

        if (!$currentmultiplayergame || $currentmultiplayergame->status !== 'active') {
            redirect(
                $crossduelviewurl,
                get_string('mp_no_active', 'crossduel'),
                null,
                \core\output\notification::NOTIFY_WARNING,
            );
        }

        $displayedgame = optional_param('displayedgame', (int)$currentmultiplayergame->id, PARAM_INT);
        if ($displayedgame !== (int)$currentmultiplayergame->id) {
            redirect($crossduelviewurl, get_string('gamechanged', 'crossduel'));
        }
        if ((int)$currentmultiplayergame->currentturn !== (int)$USER->id) {
            redirect(
                $crossduelviewurl,
                get_string('mp_not_turn', 'crossduel'),
                null,
                \core\output\notification::NOTIFY_WARNING,
            );
        }

        $userdirection = multiplayer_manager::get_user_direction($currentmultiplayergame, (int)$USER->id);
        if ($userdirection === '') {
            redirect(
                $crossduelviewurl,
                get_string('mp_role_error', 'crossduel'),
                null,
                \core\output\notification::NOTIFY_WARNING,
            );
        }

        $submissionrows = puzzle_manager::get_approved_layout_rows((int)$crossduel->id);
        $submittedwordid = optional_param('wordid', 0, PARAM_INT);
        $submittedanswer = trim((string)optional_param('useranswer', '', PARAM_TEXT));

        $targetrow = answer_manager::find_target_row($submissionrows, $submittedwordid);

        if (!$targetrow) {
            redirect(
                $crossduelviewurl,
                get_string('choosetoanswer', 'crossduel'),
                null,
                \core\output\notification::NOTIFY_WARNING,
            );
        }

        if (!multiplayer_manager::word_allowed($targetrow, $userdirection)) {
            redirect(
                $crossduelviewurl,
                get_string('mp_wrong_direction', 'crossduel'),
                null,
                \core\output\notification::NOTIFY_WARNING,
            );
        }

        $multiplayersolved = multiplayer_manager::get_solved_word_ids($currentmultiplayergame);
        if (isset($multiplayersolved[(int)$targetrow->wordid])) {
            redirect(
                $crossduelviewurl,
                get_string('mp_already_solved', 'crossduel'),
                null,
                \core\output\notification::NOTIFY_WARNING,
            );
        }

        if (answer_manager::normalize_answer($submittedanswer) === '') {
            redirect(
                $crossduelviewurl,
                get_string('error_emptyanswer', 'crossduel'),
                null,
                \core\output\notification::NOTIFY_WARNING,
            );
        }

        $correct = answer_manager::is_correct($submittedanswer, $targetrow);

        $submittedtoken = optional_param('formtoken', '', PARAM_ALPHANUM);
        if (!answer_feedback::consume($crossduel, $submittedtoken)) {
            redirect($crossduelviewurl, get_string('staleanswer', 'crossduel'));
        }
        $move = static function (stdClass $fresh) use (
            $context,
            $USER,
            $submissionrows,
            $targetrow,
            $submittedanswer,
            $correct
        ): bool {
            global $DB;

            if ((int)$fresh->currentturn !== (int)$USER->id) {
                return false;
            }
            if (!game_control::eligible($context, (int)$fresh->playera, (int)$fresh->playerb)) {
                return false;
            }
            $solved = multiplayer_manager::get_solved_word_ids($fresh);
            if (isset($solved[(int)$targetrow->wordid])) {
                return false;
            }
            $transaction = $DB->start_delegated_transaction();
            multiplayer_manager::store_move($fresh, $submissionrows, (int)$USER->id, $targetrow, $submittedanswer, $correct);
            $updated = $DB->get_record('crossduel_game', ['id' => $fresh->id], '*', MUST_EXIST);
            multiplayer_manager::finalize_if_complete($updated, $submissionrows);
            $transaction->allow_commit();
            return true;
        };
        if (!game_control::change((int)$crossduel->id, (int)$currentmultiplayergame->id, 'active', $move)) {
            redirect($crossduelviewurl, get_string('gamechanged', 'crossduel'), null, \core\output\notification::NOTIFY_WARNING);
        }

        $message = answer_feedback::pair(
            $crossduel,
            (int)$currentmultiplayergame->id,
            $submittedwordid,
            count($submissionrows),
            $correct ? 'right' : 'wrong'
        );
        $type = $correct ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
        redirect($crossduelviewurl, $message, null, $type);
    }

    /*
    * -------------------------------------------------------------
    * Load approved layout if present
    * -------------------------------------------------------------
    */
    $layoutrows = [];
    $grid = [];
    $bounds = [];
    $matrix = [];
    $clues = [
    'across' => [],
    'down' => [],
    ];
    $startcellnumbers = [];
    $revealedcells = [];
    $attempt = null;
    $solvedwordids = [];
    $submissionmessage = '';
    $submissionok = false;

    if (!empty($crossduel->layoutapproved)) {
        $layoutrows = puzzle_manager::get_approved_layout_rows((int)$crossduel->id);

        if (!empty($layoutrows)) {
            $attempt = attempt_manager::get_or_create_attempt((int)$crossduel->id, (int)$USER->id);

            if (data_submitted() && optional_param('submitanswer', '', PARAM_TEXT) !== '') {
                require_sesskey();

                if ($currentmultiplayergame && in_array($currentmultiplayergame->status, ['active', 'completed'], true)) {
                    redirect($crossduelviewurl, get_string('gamechanged', 'crossduel'));
                }
                $submittedwordid = optional_param('wordid', 0, PARAM_INT);
                $submittedanswer = trim((string)optional_param('useranswer', '', PARAM_TEXT));

                $targetrow = answer_manager::find_target_row($layoutrows, $submittedwordid);

                if (!$targetrow) {
                    redirect(
                        $crossduelviewurl,
                        get_string('choosetoanswer', 'crossduel'),
                        null,
                        \core\output\notification::NOTIFY_WARNING,
                    );
                } else if (answer_manager::normalize_answer($submittedanswer) === '') {
                    redirect(
                        $crossduelviewurl,
                        get_string('error_emptyanswer', 'crossduel'),
                        null,
                        \core\output\notification::NOTIFY_WARNING,
                    );
                } else {
                    $solved = attempt_manager::get_solved_word_ids((int)$attempt->id);
                    $submittedtoken = optional_param('formtoken', '', PARAM_ALPHANUM);
                    if (isset($solved[$submittedwordid]) || !answer_feedback::consume($crossduel, $submittedtoken)) {
                        redirect($crossduelviewurl, get_string('staleanswer', 'crossduel'));
                    }
                    $correct = answer_manager::is_correct($submittedanswer, $targetrow);

                    if (!empty($crossduel->allowreplay)) {
                        $same = optional_param('attemptref', 0, PARAM_INT) === (int)$attempt->id;
                        if (
                            !$same || !replay_manager::submit(
                                $crossduel,
                                $attempt,
                                $layoutrows,
                                $submittedwordid,
                                $submittedanswer,
                                $correct
                            )
                        ) {
                            redirect($crossduelviewurl, get_string('staleanswer', 'crossduel'));
                        }
                    } else {
                        attempt_manager::store_attempt_word(
                            (int)$attempt->id,
                            (int)$targetrow->wordid,
                            $submittedanswer,
                            $correct
                        );
                        if ($correct) {
                            crossduel_update_user_grade($crossduel, (int)$USER->id);
                        }
                    }
                    $wrong = $DB->get_field('crossduel_attempt_word', 'wrongcount', [
                        'attemptid' => $attempt->id,
                        'wordid' => $submittedwordid,
                    ], MUST_EXIST);
                    $message = answer_feedback::message(
                        $crossduel,
                        count($layoutrows),
                        (int)$wrong,
                        $correct ? 'right' : 'wrong'
                    );
                    $type = $correct ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
                    redirect($crossduelviewurl, $message, null, $type);
                }
            }

            if ($currentmultiplayergame && in_array($currentmultiplayergame->status, ['active', 'completed'])) {
                $solvedwordids = multiplayer_manager::get_solved_word_ids($currentmultiplayergame);
            } else {
                $solvedwordids = attempt_manager::get_solved_word_ids((int)$attempt->id);
                if (empty($crossduel->allowreplay)) {
                    attempt_manager::update_attempt_completion($attempt, $layoutrows, $solvedwordids);
                }
            }

            $grid = puzzle_manager::build_grid($layoutrows);
            $bounds = puzzle_manager::get_bounds($layoutrows);
            $startcellnumbers = puzzle_manager::get_startcell_numbers($layoutrows);
            $revealedcells = puzzle_manager::get_activity_hints($crossduel, $layoutrows, $solvedwordids);
            // Use the board numbers for both clue lists and both answer selectors.
            $layoutrows = puzzle_manager::get_display_rows($layoutrows);
            $clues = puzzle_manager::split_clues($layoutrows);
            $matrix = puzzle_manager::build_matrix($grid, $bounds, $revealedcells, $startcellnumbers);
        }
    }

    /*
    * -------------------------------------------------------------
    * Build one combined clue selection list and detect completion
    * -------------------------------------------------------------
    */
    $singleplayeroptions = [];
    $multiplayeroptions = [];
    $allwordssolved = !empty($layoutrows);
    $userdirection = '';
    if ($currentmultiplayergame && in_array($currentmultiplayergame->status, ['active', 'completed'], true)) {
        $userdirection = multiplayer_manager::get_user_direction($currentmultiplayergame, (int)$USER->id);
    }

    // Solved clues stay in the clue list, but never become disabled form choices.
    foreach ($layoutrows as $row) {
        if (isset($solvedwordids[(int)$row->wordid])) {
            continue;
        }
        $allwordssolved = false;
        $directionlabel = get_string($row->direction === 'H' ? 'across' : 'down', 'crossduel');
        $option = [
            'wordid' => (int)$row->wordid,
            'label' => $row->cluenumber . ' ' . $directionlabel . ' - ' .
                \mod_crossduel\local\clue_display::plain($row->cluetext, $context),
        ];
        $singleplayeroptions[] = $option;
        if (multiplayer_manager::word_allowed($row, $userdirection)) {
            $multiplayeroptions[] = $option;
        }
    }

    $renderer = $PAGE->get_renderer('mod_crossduel');

    echo $OUTPUT->header();
    echo html_writer::start_div('crossduel-shell');

    echo $OUTPUT->heading(format_string($crossduel->name));

    if (game_control::can_manage($cm)) {
        $manageurl = new moodle_url('/mod/crossduel/manage.php', ['id' => $cm->id]);
        echo html_writer::link($manageurl, get_string('managegames', 'crossduel'), ['class' => 'btn btn-secondary mb-3']);
    }
    if (trim((string)$crossduel->intro) !== '') {
        echo $OUTPUT->box(format_module_intro('crossduel', $crossduel, $cm->id), 'generalbox mod_introbox', 'crossduelintro');
    }


    if (empty($crossduel->layoutapproved)) {
        echo $OUTPUT->notification(
            get_string('layoutnotapproved', 'crossduel'),
            'warning'
        );

        $layoutstatuscontext = [
            'layoutnotapproved' => true,
            'layoutmissingrows' => false,
            'layoutnotready' => get_string('layoutnotready', 'crossduel'),
            'layoutreapprove' => '',
            'showpreview' => has_capability('mod/crossduel:addinstance', $context),
            'previewurl' => (new moodle_url('/mod/crossduel/preview.php', ['id' => $cm->id]))->out(false),
        ];

        echo $renderer->render_from_template('mod_crossduel/layout_status', $layoutstatuscontext);
        echo $OUTPUT->footer();
        exit;
    }

    if (empty($layoutrows)) {
        echo $OUTPUT->notification(
            get_string('layoutmissingrows', 'crossduel'),
            'warning'
        );

        $layoutstatuscontext = [
            'layoutnotapproved' => false,
            'layoutmissingrows' => true,
            'layoutnotready' => '',
            'layoutreapprove' => get_string('layoutreapprove', 'crossduel'),
            'showpreview' => false,
            'previewurl' => '',
        ];

        echo $renderer->render_from_template('mod_crossduel/layout_status', $layoutstatuscontext);
        echo $OUTPUT->footer();
        exit;
    }
    /*
    * -------------------------------------------------------------
    * Multiplayer invitation/status section
    * -------------------------------------------------------------
    */
    $namefields = 'id,' . implode(',', \core_user\fields::for_name()->get_required_fields());
    $playersurl = new moodle_url('/mod/crossduel/view.php', ['id' => $cm->id, 'showplayers' => 1]);
    $statuscontext = [
    'playersurl' => $playersurl->out(false),
    'openplayers' => optional_param('showplayers', false, PARAM_BOOL) && !$currentmultiplayergame,
    'title' => get_string('multiplayer_title', 'crossduel'),
    'hasgame' => !empty($currentmultiplayergame),
    'hasnogame' => empty($currentmultiplayergame),
    'hasinvitedsent' => false,
    'hasinvitedreceived' => false,
    'hasactive' => false,
    'hascompleted' => false,
    'sesskey' => sesskey(),
    'actionurl' => $PAGE->url->out(false),
    'acceptlabel' => get_string('accept', 'crossduel'),
    'declinelabel' => get_string('decline', 'crossduel'),
    'invitelabel' => get_string('invite', 'crossduel'),
    ];

    if ($currentmultiplayergame) {
        $statuscontext['gameid'] = (int)$currentmultiplayergame->id;
        $opponentid = ((int)$currentmultiplayergame->playera === (int)$USER->id)
        ? (int)$currentmultiplayergame->playerb
        : (int)$currentmultiplayergame->playera;

        $opponent = core_user::get_user($opponentid, $namefields, IGNORE_MISSING);
        $opponentname = $opponent ? fullname($opponent) : get_string('unknownlearner', 'crossduel');
        $rolelabel = multiplayer_manager::get_role_label($currentmultiplayergame, (int)$USER->id);

        if ($currentmultiplayergame->status === 'invited' && (int)$currentmultiplayergame->playera === (int)$USER->id) {
            $statuscontext['hasinvitedsent'] = true;
            $statuscontext['invitationtext'] = get_string('invitation_sent', 'crossduel', $opponentname);
            $statuscontext['waitingtext'] = get_string('waiting_response', 'crossduel');
            $statuscontext['singleplayertext'] = get_string(
                empty($crossduel->allowreplay) ? 'singleplayer_available' : 'scopepending',
                'crossduel'
            );
        } else if ($currentmultiplayergame->status === 'invited' && (int)$currentmultiplayergame->playerb === (int)$USER->id) {
            $statuscontext['hasinvitedreceived'] = true;
            $statuscontext['openplayers'] = true;
            $statuscontext['gameid'] = (int)$currentmultiplayergame->id;
            $statuscontext['invitedtext'] = get_string('invited_you', 'crossduel', $opponentname);
            $statuscontext['acceptnotice'] = get_string('accept_notice', 'crossduel');
            $statuscontext['singleplayeruntilaccept'] = get_string(
                empty($crossduel->allowreplay) ? 'singleplayer_available_until_accept' : 'scopepending',
                'crossduel'
            );
        } else if ($currentmultiplayergame->status === 'active') {
            $turnuser = core_user::get_user((int)$currentmultiplayergame->currentturn, $namefields, IGNORE_MISSING);
            $turnname = $turnuser ? fullname($turnuser) : get_string('unknownlearner', 'crossduel');

            $statuscontext['hasactive'] = true;
            $statuscontext['activetext'] = get_string('already_active', 'crossduel');
            $statuscontext['opponenttext'] = get_string('opponent', 'crossduel', $opponentname);
            $statuscontext['roletext'] = get_string('yourrole', 'crossduel', $rolelabel);
            $statuscontext['turntext'] = get_string('currentturn', 'crossduel', $turnname);
            $statuscontext['lockedtext'] = get_string('singleplayer_locked', 'crossduel');
            $statuscontext['refreshtext'] = get_string('refresh_notice', 'crossduel');
        } else if ($currentmultiplayergame->status === 'completed') {
            $statuscontext['hascompleted'] = true;
            $statuscontext['completedtitle'] = get_string('completed_title', 'crossduel');
            $statuscontext['opponenttext'] = get_string('opponent', 'crossduel', $opponentname);
            $statuscontext['roletext'] = get_string('yourrole', 'crossduel', $rolelabel);
            $statuscontext['finalstatustext'] = get_string('finalsharedstatus_completed', 'crossduel');
            $statuscontext['completedcredit'] = get_string('completed_credit', 'crossduel');
            $statuscontext['completedboard'] = get_string('completed_board', 'crossduel');
        }
    } else {
        $statuscontext['hasincominginvites'] = !empty($incominginvites);
        $statuscontext['incominginvites'] = [];
        $statuscontext['availabletext'] = get_string($scope ? 'scopewide' : 'available_learners', 'crossduel');
        if ($scope === 1) {
            $statuscontext['availabletext'] .= ' ' . get_string('scopesectionlist', 'crossduel');
        }
        $statuscontext['nolearnerstext'] = get_string('no_learners', 'crossduel');
        $statuscontext['haspartners'] = !empty($availablepartners);
        $statuscontext['nopartners'] = empty($availablepartners);
        $statuscontext['availablepartners'] = [];

        if (!empty($incominginvites)) {
            $statuscontext['openplayers'] = true;
            $statuscontext['inviteswaiting'] = get_string('invites_waiting', 'crossduel');

            foreach ($incominginvites as $invite) {
                $inviter = core_user::get_user((int)$invite->playera, $namefields, IGNORE_MISSING);
                $invitername = $inviter ? fullname($inviter) : get_string('anotherlearner', 'crossduel');

                $statuscontext['incominginvites'][] = [
                'gameid' => (int)$invite->id,
                'prompt' => get_string('invite_prompt', 'crossduel', $invitername),
                'starttext' => get_string('invite_start', 'crossduel'),
                'sesskey' => sesskey(),
                'actionurl' => $PAGE->url->out(false),
                'acceptlabel' => get_string('accept', 'crossduel'),
                'declinelabel' => get_string('decline', 'crossduel'),
                ];
            }
        }

        foreach ($availablepartners as $partner) {
            $statuscontext['availablepartners'][] = [
            'userid' => (int)$partner->id,
            'fullname' => fullname($partner),
            'lastactive' => s($partner->crossduel_lastactive),
            'sesskey' => sesskey(),
            'actionurl' => $PAGE->url->out(false),
            'invitelabel' => get_string('invite', 'crossduel'),
            ];
        }
    }

    echo $renderer->render_from_template('mod_crossduel/multiplayer_status_panel', $statuscontext);

    if (!empty($layoutrows)) {
        $rules = answer_feedback::rules($crossduel, count($layoutrows));
        $rule = empty($crossduel->useaverage) ? 'replayhighrule' : 'replayavgrule';
        $rules .= ' ' . get_string(empty($crossduel->allowreplay) ? 'replaysingle' : $rule, 'crossduel');
        echo html_writer::div(s($rules), 'alert alert-info');
        if (($currentmultiplayergame->status ?? '') === 'active' && (float)$crossduel->wordpenalty > 0) {
            $estimate = clone $currentmultiplayergame;
            \mod_crossduel\local\scoring::finish($crossduel, $estimate, count($layoutrows));
            $limit = (int)$estimate->playera === (int)$USER->id ? $estimate->playerascore : $estimate->playerbscore;
            $notice = get_string('pairlimit', 'crossduel', format_float($limit, 2));
            echo html_writer::div($notice, 'alert alert-info', ['role' => 'status']);
        }
        if ($allwordssolved && $crossduel->grade > 0) {
            if (empty($crossduel->allowreplay)) {
                $earned = crossduel_get_user_grade_record($crossduel, (int)$USER->id)->rawgrade;
            } else if (($currentmultiplayergame->status ?? '') === 'completed') {
                $field = (int)$currentmultiplayergame->playera === (int)$USER->id ? 'playerascore' : 'playerbscore';
                $earned = $currentmultiplayergame->$field;
            } else {
                $earned = $attempt->solomark;
            }
            $marks = ['earned' => format_float($earned, 2), 'maximum' => format_float($crossduel->grade, 2)];
            echo html_writer::div(get_string('boardaward', 'crossduel', $marks), 'alert alert-success');
        }
    }
    if (!empty($crossduel->allowreplay) && $attempt) {
        $summary = replay_grades::summary($crossduel, (int)$USER->id);
        if ($summary !== '') {
            echo html_writer::div(s($summary), 'alert alert-info', ['role' => 'status']);
        }
        if ($allwordssolved && ($currentmultiplayergame ?? $attempt)->status === 'completed') {
            $again = new moodle_url('/mod/crossduel/view.php', [
                'id' => $cm->id,
                'replayattempt' => $attempt->id,
                'replaygame' => $currentmultiplayergame->id ?? 0,
            ]);
            echo html_writer::div(get_string('replayhint', 'crossduel'));
            echo $OUTPUT->single_button($again, get_string('replayagain', 'crossduel'), 'post');
        }
    }
    echo html_writer::start_div('crossduel-layout');
    /*
    * -------------------------------------------------------------
    * Board and action area
    * -------------------------------------------------------------
    */
    echo html_writer::start_div();

    if ($currentmultiplayergame && in_array($currentmultiplayergame->status, ['active', 'completed'])) {
        $boardnote = get_string('boardnote_multiplayer', 'crossduel');
    } else {
        $boardnote = get_string('boardnote_single', 'crossduel');
    }

    $boardcontext = [
    'hasmatrix' => !empty($matrix),
    'matrix' => $matrix,
    'boardnote' => $boardnote,
    ];

    echo $renderer->render_from_template('mod_crossduel/puzzle_board', $boardcontext);

    $hassingleplayerpanel = !$allwordssolved
        && (empty($crossduel->allowreplay) || !$currentmultiplayergame)
        && !($currentmultiplayergame && in_array($currentmultiplayergame->status, ['active', 'completed']));
    $formtoken = answer_feedback::issue($crossduel);
    $singleplayercontext = [
    'attemptref' => $attempt->id ?? 0,
    'hassingleplayerpanel' => $hassingleplayerpanel,
    'solvedcount' => count($solvedwordids),
    'totalcount' => count($layoutrows),
    'progressnote' => get_string('solvedwordsprogress', 'crossduel', [
        'solved' => count($solvedwordids),
        'total' => count($layoutrows),
    ]),
    'sesskey' => sesskey(),
    'actionurl' => $PAGE->url->out(false),
    'formtoken' => $formtoken,
    'clueselectoptions' => $singleplayeroptions,
    ];

    echo $renderer->render_from_template('mod_crossduel/singleplayer_answer_panel', $singleplayercontext);

    $hasactivemultiplayerpanel = $currentmultiplayergame && $currentmultiplayergame->status === 'active' && !$allwordssolved;
    $hascompletedmultiplayerpanel = $currentmultiplayergame && $currentmultiplayergame->status === 'completed';
    $multiplayerrolelabel = '';
    $ismyturn = false;

    if ($currentmultiplayergame) {
        $multiplayerrolelabel = multiplayer_manager::get_role_label($currentmultiplayergame, (int)$USER->id);
        $ismyturn = ((int)$currentmultiplayergame->currentturn === (int)$USER->id);
    }

    $multiplayercontext = [
    'gameid' => (int)($currentmultiplayergame->id ?? 0),
    'hasactivepanel' => $hasactivemultiplayerpanel,
    'hascompletedpanel' => $hascompletedmultiplayerpanel,
    'rolelabel' => $multiplayerrolelabel,
    'turnmessage' => $ismyturn ? get_string('mp_turn_yes', 'crossduel') : get_string('mp_turn_no', 'crossduel'),
    'multiplayerallsolved' => $allwordssolved,
    'hasnooptions' => !$allwordssolved && empty($multiplayeroptions),
    'isnotmyturn' => !$allwordssolved && !empty($multiplayeroptions) && !$ismyturn,
    'showform' => !$allwordssolved && !empty($multiplayeroptions) && $ismyturn,
    'sesskey' => sesskey(),
    'actionurl' => $PAGE->url->out(false),
    'formtoken' => $formtoken,
    'clueselectoptions' => $multiplayeroptions,
    ];

    echo $renderer->render_from_template('mod_crossduel/multiplayer_panel', $multiplayercontext);
    /*
    * -------------------------------------------------------------
    * Clues panel first
    * -------------------------------------------------------------
    */
    $acrossclues = [];
    foreach ($clues['across'] as $clue) {
        $issolved = isset($solvedwordids[$clue['wordid']]);
        $status = $issolved ? get_string('solved', 'crossduel') : get_string('unsolved', 'crossduel');

        $acrossclues[] = [
        'cluenumber' => (int)$clue['cluenumber'],
        'clue' => \mod_crossduel\local\clue_display::plain($clue['clue'], $context),
        'tickhtml' => $issolved ? html_writer::tag('span', '✓', ['class' => 'crossduel-tick']) : '',
        'meta' => get_string('answerlengthstatus', 'crossduel', [
            'length' => answer_manager::enumeration($clue['word']),
            'status' => $status,
        ]),
        ];
    }

    $downclues = [];
    foreach ($clues['down'] as $clue) {
        $issolved = isset($solvedwordids[$clue['wordid']]);
        $status = $issolved ? get_string('solved', 'crossduel') : get_string('unsolved', 'crossduel');

        $downclues[] = [
        'cluenumber' => (int)$clue['cluenumber'],
        'clue' => \mod_crossduel\local\clue_display::plain($clue['clue'], $context),
        'tickhtml' => $issolved ? html_writer::tag('span', '✓', ['class' => 'crossduel-tick']) : '',
        'meta' => get_string('answerlengthstatus', 'crossduel', [
            'length' => answer_manager::enumeration($clue['word']),
            'status' => $status,
        ]),
        ];
    }

    $cluescontext = [
    'hasacross' => !empty($acrossclues),
    'across' => $acrossclues,
    'hasdown' => !empty($downclues),
    'down' => $downclues,
    ];

    if (preg_match('/[\s\p{Pd}]/u', implode('', array_column($layoutrows, 'rawword')))) {
        echo html_writer::tag('p', get_string('wordformat', 'crossduel'));
    }
    echo $renderer->render_from_template('mod_crossduel/clues_panel', $cluescontext);

    $completioncardscontext = [
    'showpuzzlecomplete' => $allwordssolved && !($currentmultiplayergame && $currentmultiplayergame->status === 'completed'),
    'showmultiplayercomplete' => $currentmultiplayergame && $currentmultiplayergame->status === 'completed',
    ];

    echo $renderer->render_from_template('mod_crossduel/completion_cards', $completioncardscontext);
    echo html_writer::end_div(); // Layout.

    echo html_writer::end_div(); // Shell.

    /*
    * -------------------------------------------------------------
    * Automatic polling using Moodle AMD + External Services
    * -------------------------------------------------------------
    */
    $initialpollstate = [
    'gameid' => $currentmultiplayergame ? (int)$currentmultiplayergame->id : 0,
    'status' => $currentmultiplayergame ? (string)$currentmultiplayergame->status : '',
    'timemodified' => $currentmultiplayergame ? (int)$currentmultiplayergame->timemodified : 0,
    'lastmovetime' => $currentmultiplayergame ? (int)$currentmultiplayergame->lastmovetime : 0,
    ];

    if ($initialpollstate['status'] !== 'completed') {
        $PAGE->requires->js_call_amd('mod_crossduel/poller', 'init', [(int)$cm->id, $initialpollstate]);
    }

    echo $OUTPUT->footer();
