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
 * English language strings for CrossDuel.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['accept'] = 'Accept';
$string['accept_notice'] = 'Accepting will activate multiplayer lock mode for both players.';
$string['across'] = 'Across';
$string['activityname'] = 'Activity name';
$string['activityname_label'] = 'Activity: {$a}';
$string['activitysummary'] = 'Activity summary';
$string['already_active'] = 'You are now in a multiplayer Cross Duel session.';
$string['anotherlearner'] = 'Another learner';
$string['answer_length'] = 'Answer length: {$a}';
$string['answerlengthstatus'] = 'Answer length: {$a->length} | Status: {$a->status}';
$string['approve_layout'] = 'Approve this draft layout';
$string['available_learners'] = 'Available learners are currently in this Cross Duel activity, have not yet passed it, and are not already busy in another Cross Duel game.';
$string['backtoactivity'] = 'Back to activity';
$string['boardnote_multiplayer'] = 'Numbered cells mark the start of clues. Blue-tinted cells are prefilled clue letters. The board is visible in read-only multiplayer mode and updates when you refresh.';
$string['boardnote_single'] = 'Numbered cells mark the start of clues. Blue-tinted cells are prefilled clue letters. Hidden cells will become visible when you solve a word.';
$string['boardtitle'] = 'Cross Duel board';
$string['chooseclue'] = 'Choose clue';
$string['chooseyourclue'] = 'Choose your clue';
$string['clues'] = 'Clues';
$string['completed_board'] = 'The final board remains visible below as the completed multiplayer result.';
$string['completed_credit'] = 'The shared puzzle has been completed. Equal full credit has been awarded to both players.';
$string['completed_title'] = 'Multiplayer Cross Duel completed ✓';
$string['confirmend'] = 'I understand this ends the session for both players. Unfinished teamwork earns no grade.';
$string['correct_answer'] = 'Correct. That word is now revealed on your board and your grade has been updated.';
$string['crossduel:addinstance'] = 'Add a new Cross Duel activity';
$string['crossduel:play'] = 'Play Cross Duel';
$string['crossduelinstructions'] = 'How to enter words and clues';
$string['crossduelsettings'] = 'Cross Duel settings';
$string['currentturn'] = 'Current turn: {$a}';
$string['decline'] = 'Decline';
$string['direction_horizontal'] = 'Horizontal';
$string['direction_vertical'] = 'Vertical';
$string['down'] = 'Down';
$string['draftapproved'] = 'Draft layout approved and saved successfully.';
$string['draftgrid'] = 'Draft grid preview';
$string['editsettings'] = 'Edit settings';
$string['endgame'] = 'End session';
$string['entriesfound'] = 'Stored entries found: {$a}';
$string['err_active_or_pending'] = 'You already have an active or pending multiplayer game in this activity.';
$string['err_another_active_or_pending'] = 'You already have another active or pending multiplayer game in this activity.';
$string['err_invitation_unavailable'] = 'This invitation is no longer available.';
$string['err_learner_not_available'] = 'That learner is no longer available for this activity.';
$string['error_emptyanswer'] = 'Please type an answer before submitting.';
$string['error_notfound'] = 'The selected clue could not be found in this approved layout.';
$string['finalsharedstatus_completed'] = 'Final shared status: Completed';
$string['gamechanged'] = 'The session is unavailable or has changed. Refresh and check your pairing.';
$string['gamefinished'] = 'This game is finished';
$string['gameidentifier'] = 'Game number shown to the players';
$string['gamenumber'] = 'Game number {$a}. Refresh the page if your partner ends the session.';
$string['gamereleased'] = 'Session ended. Both players can refresh their pages.';
$string['gamestate'] = 'Current status';
$string['gridnote'] = 'Filled cells represent letters placed by the generator. Dark cells are unused spaces inside the current rectangular preview window.';
$string['hidedetails'] = 'Hide details';
$string['incorrect_answer'] = 'That answer is not correct yet. Please try again.';
$string['instructions_example1'] = 'algorithm|A step-by-step procedure for solving a problem';
$string['instructions_example2'] = 'variable|A named value that can change';
$string['instructions_example3'] = 'loop|A repeated sequence of instructions';
$string['instructions_examples'] = 'Examples:';
$string['instructions_line1'] = 'Enter one word and clue per line using the format:';
$string['instructions_line2'] = 'word|clue';
$string['instructions_rule1'] = '- Text before | is the answer word';
$string['instructions_rule2'] = '- Text after | is the clue';
$string['instructions_rule3'] = '- Use one entry per line';
$string['instructions_rule4'] = '- Blank lines are ignored';
$string['instructions_rule5'] = '- Maximum allowed: 50 entries';
$string['instructions_rule6'] = '- For version 1, simple single words are safest';
$string['instructions_rules'] = 'Rules:';
$string['invalidwordformat'] = 'Each line must use the format word|clue.';
$string['invitation_accepted_active'] = 'Invitation accepted. The multiplayer game is now active.';
$string['invitation_already_declined'] = 'This invitation was already declined.';
$string['invitation_declined'] = 'Invitation declined.';
$string['invitation_sent'] = 'Invitation sent to {$a}.';
$string['invitation_sent_success'] = 'Invitation sent successfully.';
$string['invite'] = 'Invite';
$string['invite_prompt'] = '{$a} wants to play Cross Duel with you.';
$string['invite_start'] = 'Accepting will start the multiplayer session.';
$string['invited_you'] = '{$a} has invited you to play Cross Duel.';
$string['inviteplayer'] = 'Invite player';
$string['invites_waiting'] = 'You have invitation(s) waiting:';
$string['layoutapproved_label'] = 'Layout approved: {$a}';
$string['layoutmissingrows'] = 'This activity says the layout is approved, but no stored layout rows were found.';
$string['layoutnotapproved'] = 'This puzzle is not ready yet. The teacher must preview and approve a layout first.';
$string['layoutnotready'] = 'This activity has been created, but the crossword layout has not yet been previewed and approved by the teacher.';
$string['layoutreapprove'] = 'The teacher may need to return to the preview page and approve the draft again.';
$string['managegames'] = 'Manage games';
$string['modulename'] = 'Cross Duel';
$string['modulenameplural'] = 'Cross Duels';
$string['mp_all_solved'] = 'All multiplayer clues are solved.';
$string['mp_already_active'] = 'This multiplayer game is already active.';
$string['mp_already_solved'] = 'That multiplayer clue has already been solved.';
$string['mp_clue_missing'] = 'The selected multiplayer clue could not be found.';
$string['mp_correct'] = 'Correct multiplayer answer submitted. Refresh the other browser to see the shared update.';
$string['mp_empty'] = 'Please type an answer before submitting.';
$string['mp_incorrect'] = 'That multiplayer answer is not correct. Turn has passed to the other player.';
$string['mp_lastmove_completed'] = 'Multiplayer puzzle completed';
$string['mp_lastmove_correct_submitted'] = 'Correct multiplayer answer submitted';
$string['mp_lastmove_incorrect_submitted'] = 'Incorrect multiplayer answer submitted';
$string['mp_lastmove_invitation_accepted'] = 'Invitation accepted';
$string['mp_lastmove_invitation_declined'] = 'Invitation declined';
$string['mp_lastmove_invitation_sent'] = 'Invitation sent';
$string['mp_move_correct'] = 'Correct multiplayer answer';
$string['mp_move_incorrect'] = 'Incorrect multiplayer answer';
$string['mp_no_active'] = 'There is no active multiplayer game for this activity.';
$string['mp_no_further_answers'] = 'No further answers are needed. This shared puzzle has been completed successfully.';
$string['mp_none_in_direction'] = 'No unsolved clues remain in your direction.';
$string['mp_not_turn'] = 'It is not your turn.';
$string['mp_refresh_confirm'] = 'You may refresh to confirm the final shared board and grade state, but the activity will remain in multiplayer completion view rather than dropping back to solo mode.';
$string['mp_refresh_your_turn'] = 'Refresh this page when it becomes your turn.';
$string['mp_remaining_other'] = 'The remaining clues belong to the other player. Refresh after they move.';
$string['mp_role_error'] = 'Your multiplayer role is not assigned correctly.';
$string['mp_turn_no'] = 'It is not your turn yet. Refresh after the other player moves.';
$string['mp_turn_yes'] = 'It is your turn. You may answer one clue from your own direction.';
$string['mp_wrong_direction'] = 'You may only answer clues from your own multiplayer direction.';
$string['multiplayer_done'] = 'Well done. Both players have successfully completed this assignment.';
$string['multiplayer_done_note'] = 'The completed shared board remains visible below so that both players can see the final result together.';
$string['multiplayer_title'] = 'Play with another learner';
$string['multiplayercompleted'] = 'Multiplayer completed';
$string['multiplayerpanel'] = 'Multiplayer action panel';
$string['nextstep'] = 'Next step';
$string['nextstepdesc'] = 'You can now approve this preview-only draft and save the placed words into the layout table.';
$string['no'] = 'No';
$string['no_across'] = 'No Across clues in this approved layout.';
$string['no_down'] = 'No Down clues in this approved layout.';
$string['no_learners'] = 'No learners are currently available to invite.';
$string['nodraft'] = 'There is no draft layout to approve.';
$string['nogrid'] = 'No grid could be rendered from the current draft.';
$string['nogridreconstructed'] = 'No grid could be reconstructed from the saved layout.';
$string['nonewmodules'] = 'No Cross Duel activities have been added to this course yet.';
$string['noopenpairs'] = 'There are no active games or pending invitations.';
$string['noplaced'] = 'No words could be placed in the current draft.';
$string['noskipped'] = 'No words were skipped in this draft.';
$string['notyourturn'] = 'Waiting for the other player';
$string['nowords'] = 'Please enter at least one valid word.';
$string['ongoinggame'] = 'Active game';
$string['openpreview'] = 'Open preview page';
$string['opponent'] = 'Opponent: {$a}';
$string['passpercent_label'] = 'Pass percentage: {$a}';
$string['passpercentage'] = 'Solo progress cut-off for invitations (%)';
$string['passpercentagehelptext'] = 'Learners at or above this solo progress cannot start or accept a new partnership. Set the Gradebook pass mark separately.';
$string['passpercentagevalidation'] = 'Must be between 0 and 100.';
$string['pendingoffer'] = 'Pending invitation';
$string['placedcount'] = 'Placed in draft: {$a}';
$string['placedwords'] = 'Placed words in draft layout';
$string['pluginadministration'] = 'Cross Duel administration';
$string['pluginname'] = 'Cross Duel';
$string['presence_lastseen'] = 'In this activity now · Last seen: {$a}';
$string['previewheading'] = 'Cross Duel preview';
$string['previewintro1'] = 'This page generates a cautious version-1 draft layout from the stored word list.';
$string['previewintro2'] = 'The generator prioritises reliability and clean intersections over perfect density.';
$string['previewtitle'] = 'Preview: {$a}';
$string['privacy:metadata:crossduel_attempt'] = 'Stores a learner\'s single-player attempt record for a Cross Duel activity.';
$string['privacy:metadata:crossduel_attempt:status'] = 'The status of the attempt, such as in progress or completed.';
$string['privacy:metadata:crossduel_attempt:timecreated'] = 'The time when the attempt was created.';
$string['privacy:metadata:crossduel_attempt:timemodified'] = 'The time when the attempt was last modified.';
$string['privacy:metadata:crossduel_attempt:userid'] = 'The ID of the user making the single-player attempt.';
$string['privacy:metadata:crossduel_attempt_word'] = 'Stores per-word answer and solve-state data inside a learner\'s single-player attempt.';
$string['privacy:metadata:crossduel_attempt_word:attemptid'] = 'The attempt to which this word record belongs.';
$string['privacy:metadata:crossduel_attempt_word:issolved'] = 'Whether the learner solved this word correctly.';
$string['privacy:metadata:crossduel_attempt_word:timeanswered'] = 'The time when the learner last answered this word.';
$string['privacy:metadata:crossduel_attempt_word:useranswer'] = 'The most recent answer submitted by the learner for this word.';
$string['privacy:metadata:crossduel_attempt_word:wordid'] = 'The puzzle word referenced by this record.';
$string['privacy:metadata:crossduel_game'] = 'Stores shared multiplayer game session data for Cross Duel.';
$string['privacy:metadata:crossduel_game:currentturn'] = 'The user ID whose turn it currently is.';
$string['privacy:metadata:crossduel_game:horizontalplayer'] = 'The user ID assigned the horizontal clues.';
$string['privacy:metadata:crossduel_game:lastmove'] = 'A readable summary of the most recent move in the game.';
$string['privacy:metadata:crossduel_game:lastmovetime'] = 'The time when the most recent move was made.';
$string['privacy:metadata:crossduel_game:lastplayer'] = 'The user ID of the learner who made the most recent move.';
$string['privacy:metadata:crossduel_game:playera'] = 'The user ID of Player A in the multiplayer game.';
$string['privacy:metadata:crossduel_game:playerb'] = 'The user ID of Player B in the multiplayer game.';
$string['privacy:metadata:crossduel_game:status'] = 'The current status of the multiplayer game.';
$string['privacy:metadata:crossduel_game:timecreated'] = 'The time when the multiplayer game was created.';
$string['privacy:metadata:crossduel_game:timemodified'] = 'The time when the multiplayer game was last modified.';
$string['privacy:metadata:crossduel_game:verticalplayer'] = 'The user ID assigned the vertical clues.';
$string['privacy:metadata:crossduel_move'] = 'Stores a learner\'s multiplayer moves in Cross Duel.';
$string['privacy:metadata:crossduel_move:correct'] = 'Whether the submitted answer was correct.';
$string['privacy:metadata:crossduel_move:direction'] = 'The direction of the word attempted in this move.';
$string['privacy:metadata:crossduel_move:movesummary'] = 'A readable summary of the move.';
$string['privacy:metadata:crossduel_move:pointsawarded'] = 'The points awarded for the move.';
$string['privacy:metadata:crossduel_move:submittedanswer'] = 'The answer submitted by the learner.';
$string['privacy:metadata:crossduel_move:timecreated'] = 'The time when the move was created.';
$string['privacy:metadata:crossduel_move:userid'] = 'The user ID of the learner who made the move.';
$string['privacy:metadata:crossduel_move:wordid'] = 'The puzzle word attempted in this move.';
$string['privacy:metadata:crossduel_presence'] = 'Stores recent activity presence for a learner inside a specific Cross Duel activity.';
$string['privacy:metadata:crossduel_presence:lastseen'] = 'The most recent time the learner was seen in this Cross Duel activity.';
$string['privacy:metadata:crossduel_presence:userid'] = 'The user ID of the learner currently present in the activity.';
$string['puzzle_complete'] = 'Puzzle completed ✓';
$string['puzzle_done'] = 'Well done. You have solved all the clues in this Cross Duel activity.';
$string['refresh_notice'] = 'Refresh the page to see your partner\'s latest move.';
$string['releaseheading'] = 'Release players from a stalled session';
$string['resetfailed'] = 'Unable to reset Cross Duel grades.';
$string['resetprogress'] = 'Delete Cross Duel games, moves, solo attempts, presence and associated grades';
$string['revealpercent'] = 'Percentage of letters revealed at the start';
$string['revealpercent_label'] = 'Reveal percentage: {$a}';
$string['revealpercenthelptext'] = 'New activities count each crossing once and round to the nearest whole cell, with half rounded up. First letters have priority. Hints stop before giving away a whole answer. A small percentage can give zero hints on a small board. Older activities retain their original first-letter hints.';
$string['revealpercentvalidation'] = 'Must be between 5 and 50.';
$string['role_not_assigned'] = 'Not yet assigned';
$string['ruleslocked'] = 'Play has started. Duplicate this activity to change its puzzle, hints, maximum grade or pairing cut-off.';
$string['showdetails'] = 'Show details';
$string['singleplayer_available'] = 'Single-player answering remains available until the invitation is accepted.';
$string['singleplayer_available_until_accept'] = 'Single-player answering remains available until you accept the invitation.';
$string['singleplayer_locked'] = 'Single-player answering is locked while this multiplayer session is active.';
$string['singleplayerpanel'] = 'Single-player action panel';
$string['skipped'] = 'Skipped';
$string['skippedcount'] = 'Skipped in draft: {$a}';
$string['skippedwords'] = 'Skipped words';
$string['solved'] = 'Solved';
$string['solvedwordsprogress'] = 'Solved words: {$a->solved} of {$a->total}.';
$string['status'] = 'Status: {$a}';
$string['submitanswer'] = 'Submit answer';
$string['submitmultiplayeranswer'] = 'Submit multiplayer answer';
$string['subtitle_active'] = 'You are now in a multiplayer Cross Duel session. Refresh the page to see your partner\'s latest move.';
$string['subtitle_completed'] = 'This multiplayer Cross Duel session has been completed successfully. The final shared board remains visible below.';
$string['subtitle_single'] = 'You can solve this puzzle one clue at a time, or invite another learner to start a multiplayer Cross Duel session.';
$string['toomanywords'] = 'Please enter no more than 50 words.';
$string['unknownlearner'] = 'Unknown learner';
$string['unsolved'] = 'Unsolved';
$string['waiting_response'] = 'Waiting for a response. Unanswered invitations expire after 15 minutes.';
$string['waitingforopponent'] = 'Waiting for opponent';
$string['welcome'] = 'Welcome to Cross Duel';
$string['withdrawinvite'] = 'Withdraw invitation';
$string['wordlist'] = 'Word list';
$string['wordlist_help'] = 'Enter one word and clue per line using the format word|clue.';
$string['yes'] = 'Yes';
$string['youranswer'] = 'Your answer';
$string['yourmultiplayerrole'] = 'Your multiplayer role: {$a}.';
$string['yourpuzzleboard'] = 'Your puzzle board';
$string['yourrole'] = 'Your role: {$a}';
$string['yourturn'] = 'It is your turn';
