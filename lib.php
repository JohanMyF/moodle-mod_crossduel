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
 * Moodle callbacks for CrossDuel.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Returns the features supported by this activity module.
 *
 * @param string $feature A Moodle feature constant.
 * @return mixed
 */
function crossduel_supports($feature) {
    switch ($feature) {
        case FEATURE_GROUPS:
            return true;

        case FEATURE_GROUPINGS:
            return true;

        case FEATURE_MOD_INTRO:
            return true;

        case FEATURE_SHOW_DESCRIPTION:
            return true;

        case FEATURE_GRADE_HAS_GRADE:
            return true;

        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;

        case FEATURE_BACKUP_MOODLE2:
            return true;

        default:
            return null;
    }
}

/**
 * Parse the raw teacher-entered word list into structured rows.
 *
 * Expected input format per non-blank line:
 *   word|clue
 *
 * @param string $rawtext
 * @return array
 */
function crossduel_parse_wordlist(string $rawtext): array {
    $rows = [];
    $lines = preg_split('/\r\n|\r|\n/', $rawtext);
    $sortorder = 1;

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '') {
            continue;
        }

        if (substr_count($line, '|') !== 1) {
            continue;
        }

        [$word, $clue] = array_map('trim', explode('|', $line, 2));

        if ($word === '' || $clue === '') {
            continue;
        }

        $normalized = core_text::strtoupper($word);
        $normalized = preg_replace('/[^[:alnum:]]/u', '', $normalized);

        if ($normalized === '') {
            continue;
        }

        $rows[] = [
            'rawword' => $word,
            'normalizedword' => $normalized,
            'cluetext' => $clue,
            'wordlength' => core_text::strlen($normalized),
            'sortorder' => $sortorder,
        ];

        $sortorder++;
    }

    return $rows;
}

/**
 * Replace all structured word rows for one Cross Duel activity.
 *
 * @param int $crossduelid
 * @param string $rawwordlist
 * @return void
 */
function crossduel_refresh_word_rows(int $crossduelid, string $rawwordlist): void {
    global $DB;

    $DB->delete_records('crossduel_word', ['crossduelid' => $crossduelid]);

    $rows = crossduel_parse_wordlist($rawwordlist);

    foreach ($rows as $row) {
        $record = new stdClass();
        $record->crossduelid = $crossduelid;
        $record->rawword = $row['rawword'];
        $record->normalizedword = $row['normalizedword'];
        $record->cluetext = $row['cluetext'];
        $record->wordlength = $row['wordlength'];
        $record->sortorder = $row['sortorder'];
        $record->enabled = 1;

        $DB->insert_record('crossduel_word', $record);
    }
}

/**
 * Creates a new Cross Duel activity instance.
 *
 * @param stdClass $data
 * @param mod_crossduel_mod_form|null $mform Activity form, if supplied by Moodle.
 * @return int|false Instance identifier or false on cancellation.
 */
function crossduel_add_instance($data, $mform) {
    global $DB;

    if ($mform instanceof mod_crossduel_mod_form && $mform->is_cancelled()) {
        return false;
    }

    \mod_crossduel\local\invitation_policy::validate($data);
    \mod_crossduel\local\scoring::settings($data);
    $data->intelligenthints = 1;
    $data->timecreated = time();
    $data->timemodified = time();
    $data->layoutapproved = 0;

    $data->id = $DB->insert_record('crossduel', $data);

    crossduel_refresh_word_rows((int)$data->id, (string)($data->wordlist ?? ''));

    crossduel_grade_item_update($data);

    return $data->id;
}

/**
 * Updates an existing Cross Duel activity instance.
 *
 * IMPORTANT:
 * Once learner play data exists, the puzzle definition is treated as locked.
 * Teachers should duplicate or create a new activity rather than altering a
 * live puzzle that already has attempts or multiplayer games attached to it.
 *
 * @param stdClass $data
 * @param mod_crossduel_mod_form|null $mform Activity form, if supplied by Moodle.
 * @return bool
 */
function crossduel_update_instance($data, $mform) {
    global $DB;

    if ($mform instanceof mod_crossduel_mod_form && $mform->is_cancelled()) {
        return false;
    }

    \mod_crossduel\local\invitation_policy::validate($data);
    \mod_crossduel\local\scoring::settings($data);
    $data->id = $data->instance;

    $old = $DB->get_record('crossduel', ['id' => $data->id], '*', MUST_EXIST);
    $data->timemodified = time();
    $wordlist = (string)($data->wordlist ?? $old->wordlist);
    $changed = crossduel_parse_wordlist($wordlist) !== crossduel_parse_wordlist((string)$old->wordlist);
    if (crossduel_has_history($data->id)) {
        if ($changed || crossduel_rules_changed($old, $data)) {
            throw new moodle_exception('ruleslocked', 'crossduel');
        }
    }
    $data->intelligenthints = $old->intelligenthints;
    $data->layoutapproved = $changed ? 0 : $old->layoutapproved;
    $transaction = $DB->start_delegated_transaction();
    $result = $DB->update_record('crossduel', $data);
    if ($changed) {
        crossduel_refresh_word_rows((int)$data->id, $wordlist);
        $DB->delete_records('crossduel_layoutslot', ['crossduelid' => $data->id]);
    }
    crossduel_grade_item_update((object)((array)$data + (array)$old));
    $transaction->allow_commit();

    return $result;
}

/**
 * Deletes a Cross Duel activity instance and its related data.
 *
 * @param int $id
 * @return bool
 */
function crossduel_delete_instance($id) {
    global $DB;

    $crossduel = $DB->get_record('crossduel', ['id' => $id], '*', IGNORE_MISSING);

    if (!$crossduel) {
        return false;
    }

    crossduel_clear_progress((int)$crossduel->id);
    $DB->delete_records('crossduel_layoutslot', ['crossduelid' => $crossduel->id]);
    $DB->delete_records('crossduel_word', ['crossduelid' => $crossduel->id]);
    $DB->delete_records('crossduel', ['id' => $crossduel->id]);

    crossduel_grade_item_delete($crossduel);

    return true;
}

/**
 * Count how many approved words exist in the currently active layout.
 *
 * @param int $crossduelid
 * @return int
 */
function crossduel_count_approved_words(int $crossduelid): int {
    global $DB;

    return (int)$DB->count_records('crossduel_layoutslot', [
        'crossduelid' => $crossduelid,
        'isactive' => 1,
    ]);
}

/**
 * Count how many approved words a given user has solved.
 *
 * @param int $crossduelid
 * @param int $userid
 * @return int
 */
function crossduel_count_user_solved_words(int $crossduelid, int $userid): int {
    global $DB;

    $sql = "
        SELECT COUNT(aw.id)
          FROM {crossduel_attempt_word} aw
          JOIN {crossduel_attempt} a
            ON a.id = aw.attemptid
         WHERE a.crossduelid = :crossduelid
           AND a.historyslot = 0
           AND a.userid = :userid
           AND aw.issolved = 1
    ";

    return (int)$DB->count_records_sql($sql, [
        'crossduelid' => $crossduelid,
        'userid' => $userid,
    ]);
}

/**
 * Calculate the solved percentage for one user on one activity.
 *
 * @param int $crossduelid
 * @param int $userid
 * @return float
 */
function crossduel_get_user_solved_percentage(int $crossduelid, int $userid): float {
    $totalwords = crossduel_count_approved_words($crossduelid);

    if ($totalwords <= 0) {
        return 0.0;
    }

    $solvedwords = crossduel_count_user_solved_words($crossduelid, $userid);

    return ($solvedwords / $totalwords) * 100.0;
}

/**
 * Build one Moodle grade object for a user from solved progress.
 *
 * IMPORTANT:
 * Moodle grade_update works best when each user grade is a stdClass object
 * with fields such as userid and rawgrade.
 *
 * @param stdClass $crossduel
 * @param int $userid
 * @return stdClass|null
 */
function crossduel_get_user_grade_record(stdClass $crossduel, int $userid): ?stdClass {
    $maxgrade = isset($crossduel->grade) ? (float)$crossduel->grade : 100.0;

    if ($maxgrade <= 0) {
        return null;
    }

    global $DB;

    if (!empty($crossduel->allowreplay)) {
        return \mod_crossduel\local\replay_grades::record($crossduel, $userid);
    }
    if ((float)($crossduel->wordpenalty ?? 0) > 0) {
        $marks = \mod_crossduel\local\scoring::marks($crossduel, $userid);
        return crossduel_make_grade($userid, 100 * ($marks[$userid] ?? 0) / $maxgrade, $maxgrade);
    }
    $completed = $DB->record_exists_select(
        'crossduel_game',
        'crossduelid = ? AND status = ? AND (playera = ? OR playerb = ?)',
        [$crossduel->id, 'completed', $userid, $userid]
    );
    $percentage = $completed ? 100.0 : crossduel_get_user_solved_percentage((int)$crossduel->id, $userid);
    return crossduel_make_grade($userid, $percentage, $maxgrade);
}

/**
 * Build an award for either grading path.
 *
 * @param int $userid Learner identifier.
 * @param float $percentage Percentage earned.
 * @param float $maxgrade Grade maximum.
 * @return stdClass
 */
function crossduel_make_grade(int $userid, float $percentage, float $maxgrade): stdClass {
    $rawgrade = round(($percentage / 100.0) * $maxgrade, 2);

    $grade = new stdClass();
    $grade->userid = $userid;
    $grade->rawgrade = $rawgrade;
    $grade->datesubmitted = time();
    $grade->dategraded = time();

    return $grade;
}

/**
 * Push one user’s current progress grade to the gradebook.
 *
 * @param stdClass $crossduel
 * @param int $userid
 * @return int
 */
function crossduel_update_user_grade(stdClass $crossduel, int $userid) {
    $grade = crossduel_get_user_grade_record($crossduel, $userid);

    if ($grade === null) {
        return crossduel_grade_item_update($crossduel);
    }

    // Key by userid for Moodle gradebook friendliness.
    $grades = [
        $userid => $grade,
    ];

    return crossduel_grade_item_update($crossduel, $grades);
}

/**
 * Creates or updates the gradebook item for this activity.
 *
 * @param stdClass $crossduel
 * @param mixed $grades
 * @return int
 */
function crossduel_grade_item_update($crossduel, $grades = null) {
    require_once(__DIR__ . '/../../lib/gradelib.php');

    $item = [];
    $item['itemname'] = clean_param($crossduel->name, PARAM_NOTAGS);
    $item['gradetype'] = GRADE_TYPE_VALUE;
    $item['grademax'] = isset($crossduel->grade) ? (float)$crossduel->grade : 100.0;
    $item['grademin'] = 0;
    if (isset($crossduel->cmidnumber)) {
        $item['idnumber'] = $crossduel->cmidnumber;
    }
    if (isset($crossduel->gradepass) && is_numeric($crossduel->gradepass)) {
        $item['gradepass'] = (float)$crossduel->gradepass;
    }
    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }

    return grade_update(
        'mod/crossduel',
        $crossduel->course,
        'mod',
        'crossduel',
        $crossduel->id,
        0,
        $grades,
        $item
    );
}

/**
 * Deletes the gradebook item for this activity.
 *
 * @param stdClass $crossduel
 * @return int
 */
function crossduel_grade_item_delete($crossduel) {
    require_once(__DIR__ . '/../../lib/gradelib.php');

    $item = [];
    $item['deleted'] = 1;

    return grade_update(
        'mod/crossduel',
        $crossduel->course,
        'mod',
        'crossduel',
        $crossduel->id,
        0,
        null,
        $item
    );
}

/**
 * Updates grades for a specific user or for all users.
 *
 * @param stdClass $crossduel
 * @param int $userid
 * @return void
 */
function crossduel_update_grades($crossduel, $userid = 0) {
    if (!empty($userid)) {
        crossduel_update_user_grade($crossduel, (int)$userid);
        return;
    }

    $maxgrade = (float)($crossduel->grade ?? 100);
    if ($maxgrade <= 0) {
        crossduel_grade_item_update($crossduel);
        return;
    }

    if (!empty($crossduel->allowreplay)) {
        \mod_crossduel\local\replay_grades::rebuild($crossduel);
        return;
    }
    if ((float)($crossduel->wordpenalty ?? 0) > 0) {
        $grades = [];
        foreach (\mod_crossduel\local\scoring::marks($crossduel) as $id => $mark) {
            $grades[$id] = crossduel_make_grade((int)$id, 100 * $mark / $maxgrade, $maxgrade);
        }
        crossduel_grade_item_update($crossduel, $grades ?: null);
        return;
    }

    crossduel_rebuild_unpenalised($crossduel, $maxgrade);
}

/**
 * Rebuild grades using the original full-credit rules for unpenalised activities.
 *
 * @param stdClass $crossduel Activity.
 * @param float $maxgrade Maximum mark.
 */
function crossduel_rebuild_unpenalised(stdClass $crossduel, float $maxgrade): void {
    global $DB;

    // Group solo answers once, including attempts with no correct answers.
    $sql = "SELECT a.userid, COUNT(aw.id) AS solved
              FROM {crossduel_attempt} a
         LEFT JOIN {crossduel_attempt_word} aw ON aw.attemptid = a.id AND aw.issolved = 1
             WHERE a.crossduelid = ? AND a.userid > 0
          GROUP BY a.userid";
    $counts = $DB->get_records_sql_menu($sql, [$crossduel->id]);
    $total = crossduel_count_approved_words($crossduel->id);
    $grades = [];
    foreach ($counts as $id => $count) {
        $percentage = $total > 0 ? 100.0 * $count / $total : 0.0;
        $grades[$id] = crossduel_make_grade((int)$id, $percentage, $maxgrade);
    }

    // Completed partnerships take precedence. Ignore anonymised player identifiers.
    $sql = "SELECT playera AS userid
              FROM {crossduel_game}
             WHERE crossduelid = ? AND status = ? AND playera > 0
             UNION
            SELECT playerb AS userid
              FROM {crossduel_game}
             WHERE crossduelid = ? AND status = ? AND playerb > 0";
    $params = [$crossduel->id, 'completed', $crossduel->id, 'completed'];
    foreach ($DB->get_fieldset_sql($sql, $params) as $id) {
        $grades[$id] = crossduel_make_grade((int)$id, 100.0, $maxgrade);
    }

    crossduel_grade_item_update($crossduel, $grades ?: null);
}

/**
 * Remove learner state from one activity without changing its puzzle.
 *
 * @param int $id Activity instance.
 */
function crossduel_clear_progress(int $id): void {
    global $DB;

    $DB->delete_records_select(
        'crossduel_move',
        'gameid IN (SELECT id FROM {crossduel_game} WHERE crossduelid = ?)',
        [$id]
    );
    $DB->delete_records_select(
        'crossduel_attempt_word',
        'attemptid IN (SELECT id FROM {crossduel_attempt} WHERE crossduelid = ?)',
        [$id]
    );
    foreach (['crossduel_game', 'crossduel_attempt', 'crossduel_presence'] as $table) {
        $DB->delete_records($table, ['crossduelid' => $id]);
    }
}

/**
 * Offer a separate course reset option for learner progress.
 *
 * @param MoodleQuickForm $mform Course reset form.
 */
function crossduel_reset_course_form_definition(&$mform): void {
    $mform->addElement('header', 'crossduelheader', get_string('modulenameplural', 'crossduel'));
    $mform->addElement('advcheckbox', 'reset_crossduel_progress', get_string('resetprogress', 'crossduel'));
}

/**
 * Require an explicit choice before removing learner progress.
 *
 * @return array
 */
function crossduel_reset_course_form_defaults(): array {
    return ['reset_crossduel_progress' => 0];
}

/**
 * Clear attempts and associated grades in the selected course.
 *
 * @param stdClass $data Course reset options.
 * @return array
 */
function crossduel_reset_userdata($data): array {
    global $DB;

    if (empty($data->reset_crossduel_progress)) {
        return [];
    }
    $transaction = $DB->start_delegated_transaction();
    foreach ($DB->get_records('crossduel', ['course' => $data->courseid]) as $activity) {
        crossduel_clear_progress((int)$activity->id);
        if (empty($data->reset_gradebook_grades) && crossduel_grade_item_update($activity, 'reset') !== GRADE_UPDATE_OK) {
            throw new moodle_exception('resetfailed', 'crossduel');
        }
    }
    $transaction->allow_commit();
    return [[
        'component' => get_string('modulenameplural', 'crossduel'),
        'item' => get_string('resetprogress', 'crossduel'),
        'error' => false,
    ]];
}

/**
 * Check for existing learner state before replacing puzzle data.
 *
 * @param int $id Activity instance.
 * @return bool
 */
function crossduel_has_history(int $id): bool {
    global $DB;
    $key = ['crossduelid' => $id];
    return $DB->record_exists('crossduel_game', $key) || $DB->record_exists('crossduel_attempt', $key);
}

/**
 * Compare settings that affect play or marks.
 *
 * @param stdClass $old Stored activity.
 * @param stdClass $data Form changes.
 * @return bool
 */
function crossduel_rules_changed(stdClass $old, stdClass $data): bool {
    foreach (['grade', 'allowreplay', 'useaverage', 'wordpenalty', 'sharedpenalty', 'revealpercent', 'passpercentage'] as $field) {
        if (isset($data->$field) && (float)$data->$field !== (float)$old->$field) {
            return true;
        }
    }
    return false;
}
