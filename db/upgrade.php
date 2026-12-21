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
 * Upgrade steps for the Presencial quiz access rule.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * Upgrade the Presencial quiz access rule database tables.
 *
 * @param int $oldversion Installed plugin version.
 * @return bool Whether the upgrade completed successfully.
 */
function xmldb_quizaccess_presencial_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();
    if ($oldversion < 2026092200) {
        $table = new xmldb_table('quizaccess_presencial');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timeopen', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeclose', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN_UNIQUE, ['quizid'], 'quiz', ['id']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026092200, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026092400) {
        $table = new xmldb_table('quizaccess_presencial');
        $field = new xmldb_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'quizid');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $DB->set_field('quizaccess_presencial', 'enabled', 1);
        upgrade_plugin_savepoint(true, 2026092400, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026100100) {
        $table = new xmldb_table('quizaccess_presencial_delegation');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timeopen', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeclose', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('origin', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'direct');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timerevoked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('revokedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'quiz', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('quizuserid', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'userid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026100100, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026100600) {
        $table = new xmldb_table('quizaccess_presencial_invite');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('tokenhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('generation', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('state', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'active');
        $table->add_field('timeexpires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN_UNIQUE, ['quizid'], 'quiz', ['id']);
        $table->add_key('createdby', XMLDB_KEY_FOREIGN, ['createdby'], 'user', ['id']);
        $table->add_index('expiry', XMLDB_INDEX_NOTUNIQUE, ['state', 'timeexpires']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026100600, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026100900) {
        $table = new xmldb_table('quizaccess_presencial_req');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attemptnumber', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, null);
        $table->add_field('state', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'pending');
        $table->add_field('active', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('expiresat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'quiz', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('identityactive_uix', XMLDB_INDEX_UNIQUE, ['quizid', 'userid', 'attemptnumber', 'active']);
        $table->add_index('stateexpiresat_ix', XMLDB_INDEX_NOTUNIQUE, ['state', 'expiresat']);
        $index = new xmldb_index('quizstateexpiry_ix', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'state', 'expiresat']);
        $table->add_index('quizstateexpiry_ix', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'state', 'expiresat']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026100900, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026101600) {
        $table = new xmldb_table('quizaccess_presencial_req');
        $field = new xmldb_field('rejectionreason', XMLDB_TYPE_TEXT, null, null, null, null, null, 'expiresat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026101600, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026110400) {
        $table = new xmldb_table('quizaccess_presencial_req');
        $hash = new xmldb_field('qrtokenhash', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'rejectionreason');
        $expiry = new xmldb_field('qrexpiresat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'qrtokenhash');
        if (!$dbman->field_exists($table, $hash)) {
            $dbman->add_field($table, $hash);
        }
        if (!$dbman->field_exists($table, $expiry)) {
            $dbman->add_field($table, $expiry);
        }
        upgrade_plugin_savepoint(true, 2026110400, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026110500) {
        $table = new xmldb_table('quizaccess_presencial_delegation');
        $field = new xmldb_field('timeexpired', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'revokedby');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110500, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026111100) {
        $indexes = [
            'quizaccess_presencial_delegation' => [
                'useridquiz' => ['userid', 'quizid'],
                'revokedbyquiz' => ['revokedby', 'quizid'],
            ],
            'quizaccess_presencial_invite' => ['createdbyquiz' => ['createdby', 'quizid']],
            'quizaccess_presencial_req' => ['useridquiz' => ['userid', 'quizid']],
        ];
        foreach ($indexes as $tablename => $tableindexes) {
            $table = new xmldb_table($tablename);
            foreach ($tableindexes as $name => $fields) {
                $index = new xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, $fields);
                if (!$dbman->index_exists($table, $index)) {
                    $dbman->add_index($table, $index);
                }
            }
        }
        upgrade_plugin_savepoint(true, 2026111100, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026112601) {
        $table = new xmldb_table('quizaccess_presencial_invite');
        $field = new xmldb_field('tokenencrypted', XMLDB_TYPE_TEXT, null, null, null, null, null, 'tokenhash');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112601, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026113000) {
        $configtable = new xmldb_table('quizaccess_presencial');
        // A later upgrade may already have removed these dates when this step is replayed.
        if (
            $dbman->field_exists($configtable, new xmldb_field('timeopen')) &&
            $dbman->field_exists($configtable, new xmldb_field('timeclose'))
        ) {
            // Keep the latest grant without restoring expired access from a replaced legacy period.
            // Revoked and superseded grants must also remain closed.
            $records = $DB->get_recordset_sql(
                'SELECT d.*, p.timeopen AS currenttimeopen, p.timeclose AS currenttimeclose
                   FROM {quizaccess_presencial_delegation} d
              LEFT JOIN {quizaccess_presencial} p ON p.quizid = d.quizid
               ORDER BY d.quizid, d.userid, d.id DESC',
            );
            $latest = null;
            $now = time();
            try {
                foreach ($records as $record) {
                    if (!$latest || $latest->quizid != $record->quizid || $latest->userid != $record->userid) {
                        $latest = $record;
                        if (
                            empty($record->timeexpired) ||
                            !isset($record->timeopen, $record->timeclose, $record->currenttimeopen, $record->currenttimeclose) ||
                            ((int) $record->timeopen === (int) $record->currenttimeopen &&
                                (int) $record->timeclose === (int) $record->currenttimeclose)
                        ) {
                            continue;
                        }
                    }
                    if ($record->timerevoked) {
                        continue;
                    }
                    $DB->update_record('quizaccess_presencial_delegation', (object) [
                        'id' => $record->id,
                        'timerevoked' => ($record->timeexpired ?? 0) ?:
                            ($latest->timecreated ?: (($record->timeclose ?? 0) ?: $now)),
                    ]);
                }
            } finally {
                $records->close();
            }
        }
        $table = new xmldb_table('quizaccess_presencial_delegation');
        foreach (['timeopen', 'timeclose', 'timeexpired'] as $name) {
            $field = new xmldb_field($name);
            if ($dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026113000, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026120400) {
        $table = new xmldb_table('quizaccess_presencial');
        foreach (['timeopen', 'timeclose'] as $name) {
            $field = new xmldb_field($name);
            if ($dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026120400, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026121700) {
        $table = new xmldb_table('quizaccess_presencial_preauth');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timerevoked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('revokedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'quiz', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('quizuserid', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'userid']);
        $table->add_index('createdbyquiz', XMLDB_INDEX_NOTUNIQUE, ['createdby', 'quizid']);
        $table->add_index('revokedbyquiz', XMLDB_INDEX_NOTUNIQUE, ['revokedby', 'quizid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $requests = new xmldb_table('quizaccess_presencial_req');
        $field = new xmldb_field('preauthorizationid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'userid');
        if (!$dbman->field_exists($requests, $field)) {
            $dbman->add_field($requests, $field);
        }
        $key = new xmldb_key(
            'preauthorizationid',
            XMLDB_KEY_FOREIGN,
            ['preauthorizationid'],
            'quizaccess_presencial_preauth',
            ['id']
        );
        if (
            !$dbman->index_exists($requests, new xmldb_index(
                'preauthorizationid',
                XMLDB_INDEX_NOTUNIQUE,
                ['preauthorizationid']
            ))
        ) {
            $dbman->add_key($requests, $key);
        }
        upgrade_plugin_savepoint(true, 2026121700, 'quizaccess', 'presencial');
    }
    if ($oldversion < 2026122000) {
        $table = new xmldb_table('quizaccess_presencial_incident');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attemptnumber', XMLDB_TYPE_INTEGER, '6', null, XMLDB_NOTNULL, null, null);
        $table->add_field('description', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('action', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'record');
        $table->add_field('noteid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'quiz', ['id']);
        $table->add_key('attemptid', XMLDB_KEY_FOREIGN, ['attemptid'], 'quiz_attempts', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('quizattempt', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'attemptid']);
        $table->add_index('quiztimecreated', XMLDB_INDEX_NOTUNIQUE, ['quizid', 'timecreated']);
        $table->add_index('useridquiz', XMLDB_INDEX_NOTUNIQUE, ['userid', 'quizid']);
        $table->add_index('createdbyquiz', XMLDB_INDEX_NOTUNIQUE, ['createdby', 'quizid']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122000, 'quizaccess', 'presencial');
    }
    return true;
}
