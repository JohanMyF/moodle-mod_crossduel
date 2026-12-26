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
 * CrossDuel database upgrades.
 *
 * @package    mod_crossduel
 * @author     Johan Venter <johan@myfutureway.co.za>
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade legacy attempt and presence tables before applying board changes.
 *
 * @param int $oldversion Installed build.
 * @param database_manager $dbman Schema manager.
 */
function crossduel_upgrade_legacy(int $oldversion, database_manager $dbman): void {
    if ($oldversion < 2026033002) {
        crossduel_upgrade_attempt_tables($dbman);
        upgrade_mod_savepoint(true, 2026033002, 'crossduel');
    }

    if ($oldversion < 2026040101) {
        crossduel_upgrade_presence($dbman);
        upgrade_mod_savepoint(true, 2026040101, 'crossduel');
    }

    if ($oldversion < 2026040106) {
        // Ensure presence exists for installations that skipped the original step.
        crossduel_upgrade_presence($dbman);
        upgrade_mod_savepoint(true, 2026040106, 'crossduel');
    }
}

/**
 * Apply schema changes in ascending build order.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_crossduel_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    crossduel_upgrade_legacy($oldversion, $dbman);

    if ($oldversion < 2026121701) {
        crossduel_upgrade_hints($dbman);
        upgrade_mod_savepoint(true, 2026121701, 'crossduel');
    }

    if ($oldversion < 2026122402) {
        crossduel_upgrade_scoring($dbman);
        upgrade_mod_savepoint(true, 2026122402, 'crossduel');
    }

    if ($oldversion < 2026122500) {
        // An earlier Alpha 2a upgrade could have created a whole-number column.
        $table = new xmldb_table('crossduel');
        $field = new xmldb_field('wordpenalty', XMLDB_TYPE_NUMBER, '5, 4', null, XMLDB_NOTNULL, null, '0', 'grade');
        $dbman->change_field_precision($table, $field);
        upgrade_mod_savepoint(true, 2026122500, 'crossduel');
    }

    if ($oldversion < 2026122501) {
        crossduel_upgrade_replay($dbman);
        upgrade_mod_savepoint(true, 2026122501, 'crossduel');
    }

    if ($oldversion < 2026122502) {
        crossduel_upgrade_invites($dbman);
        upgrade_mod_savepoint(true, 2026122502, 'crossduel');
    }

    return true;
}

/**
 * Create the original attempt tables when upgrading an early installation.
 *
 * @param database_manager $dbman Database schema manager.
 */
function crossduel_upgrade_attempt_tables(database_manager $dbman): void {
    /*
     * ---------------------------------------------------------
     * Table: crossduel_attempt
     * ---------------------------------------------------------
     */
    $table = new xmldb_table('crossduel_attempt');

    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('crossduelid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'inprogress');
    $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

    $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

    $table->add_index('crossduelid_idx', XMLDB_INDEX_NOTUNIQUE, ['crossduelid']);
    $table->add_index('userid_idx', XMLDB_INDEX_NOTUNIQUE, ['userid']);
    $table->add_index('crossduel_user_idx', XMLDB_INDEX_UNIQUE, ['crossduelid', 'userid']);

    if (!$dbman->table_exists($table)) {
        $dbman->create_table($table);
    }

    /*
     * ---------------------------------------------------------
     * Table: crossduel_attempt_word
     * ---------------------------------------------------------
     */
    $table = new xmldb_table('crossduel_attempt_word');

    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('wordid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('issolved', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('useranswer', XMLDB_TYPE_TEXT, null, null, null, null, null);
    $table->add_field('timeanswered', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

    $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

    $table->add_index('attemptid_idx', XMLDB_INDEX_NOTUNIQUE, ['attemptid']);
    $table->add_index('wordid_idx', XMLDB_INDEX_NOTUNIQUE, ['wordid']);
    $table->add_index('attempt_word_idx', XMLDB_INDEX_UNIQUE, ['attemptid', 'wordid']);

    if (!$dbman->table_exists($table)) {
        $dbman->create_table($table);
    }
}

/**
 * Preserve historical grades by leaving penalties off on existing boards.
 *
 * @param database_manager $dbman Schema manager.
 */
function crossduel_upgrade_scoring(database_manager $dbman): void {
    $fields = [
        ['crossduel', 'wordpenalty', XMLDB_TYPE_NUMBER, '5, 4', 'grade'],
        ['crossduel', 'sharedpenalty', XMLDB_TYPE_INTEGER, '1', 'wordpenalty'],
        ['crossduel_attempt_word', 'wrongcount', XMLDB_TYPE_INTEGER, '10', 'issolved'],
    ];
    foreach ($fields as [$name, $column, $type, $length, $previous]) {
        $table = new xmldb_table($name);
        $field = new xmldb_field($column, $type, $length, null, XMLDB_NOTNULL, null, '0', $previous);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
    }
}

/**
 * Ensure the lobby table exists at either historical savepoint.
 *
 * @param database_manager $dbman Database schema manager.
 */
function crossduel_upgrade_presence(database_manager $dbman): void {
    $table = new xmldb_table('crossduel_presence');

    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('crossduelid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('lastseen', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

    $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

    $table->add_index('crossduelid_idx', XMLDB_INDEX_NOTUNIQUE, ['crossduelid']);
    $table->add_index('userid_idx', XMLDB_INDEX_NOTUNIQUE, ['userid']);
    $table->add_index('lastseen_idx', XMLDB_INDEX_NOTUNIQUE, ['lastseen']);
    $table->add_index('crossduel_user_uix', XMLDB_INDEX_UNIQUE, ['crossduelid', 'userid']);

    if (!$dbman->table_exists($table)) {
        $dbman->create_table($table);
    }
}

/**
 * Keep the original opening letters on historical boards.
 *
 * @param database_manager $dbman Schema manager.
 */
function crossduel_upgrade_hints(database_manager $dbman): void {
    // Existing boards keep their original opening letters, including unfinished games.
    $table = new xmldb_table('crossduel');
    $field = new xmldb_field('intelligenthints', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'revealpercent');
    if (!$dbman->field_exists($table, $field)) {
        $dbman->add_field($table, $field);
    }
}

/**
 * Add opt-in replay without changing any existing grades or board states.
 *
 * @param database_manager $dbman Schema manager.
 */
function crossduel_upgrade_replay(database_manager $dbman): void {
    $fields = [
        ['crossduel', 'allowreplay', XMLDB_TYPE_INTEGER, '1', 'sharedpenalty'],
        ['crossduel', 'useaverage', XMLDB_TYPE_INTEGER, '1', 'allowreplay'],
        ['crossduel_game', 'lefta', XMLDB_TYPE_INTEGER, '1', 'playerbscore'],
        ['crossduel_game', 'leftb', XMLDB_TYPE_INTEGER, '1', 'lefta'],
        ['crossduel_attempt', 'historyslot', XMLDB_TYPE_INTEGER, '10', 'userid'],
        ['crossduel_attempt', 'solomark', XMLDB_TYPE_NUMBER, '10, 2', 'historyslot'],
    ];
    foreach ($fields as [$name, $column, $type, $length, $previous]) {
        $table = new xmldb_table($name);
        $field = new xmldb_field($column, $type, $length, null, XMLDB_NOTNULL, null, '0', $previous);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
    }
    $table = new xmldb_table('crossduel_attempt');
    $index = new xmldb_index('attemptslot_uix', XMLDB_INDEX_UNIQUE, ['crossduelid', 'userid', 'historyslot']);
    if (!$dbman->index_exists($table, $index)) {
        $dbman->add_index($table, $index);
    }
    $old = new xmldb_index('crossduel_user_idx', XMLDB_INDEX_UNIQUE, ['crossduelid', 'userid']);
    if ($dbman->index_exists($table, $old)) {
        $dbman->drop_index($table, $old);
    }
}

/**
 * Preserve the existing activity-only invitation rule.
 *
 * @param database_manager $dbman Schema manager.
 */
function crossduel_upgrade_invites(database_manager $dbman): void {
    $table = new xmldb_table('crossduel');
    $field = new xmldb_field('invitescope', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'useaverage');
    if (!$dbman->field_exists($table, $field)) {
        $dbman->add_field($table, $field);
    }
}
