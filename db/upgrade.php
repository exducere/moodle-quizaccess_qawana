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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Upgrade steps for quizaccess_qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_quizaccess_qawana_upgrade($oldversion) {
    if ($oldversion < 2026120600) {
        // Attempt annulment history (Qawana reports in Moodle).
        global $DB;
        $dbman = $DB->get_manager();
        $table = new xmldb_table('quizaccess_qawana_annul');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('action', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('reason', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('grade', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null);
        $table->add_field('oldsumgrades', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null);
        $table->add_field('newsumgrades', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null);
        $table->add_field('actorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('quizid', XMLDB_KEY_FOREIGN, ['quizid'], 'quiz', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('actorid', XMLDB_KEY_FOREIGN, ['actorid'], 'user', ['id']);
        $table->add_index('attemptid', XMLDB_INDEX_NOTUNIQUE, ['attemptid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120600, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026120601) {
        // What to do with the grade when the attempt has incidents (by default, hold it
        // until the teacher reviews it) and automatic review of each attempt, copying
        // its photos into Moodle.
        global $DB;
        $dbman = $DB->get_manager();
        $settings = new xmldb_table('quizaccess_qawana');
        $field = new xmldb_field('incidentpolicy', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1', 'required');
        if (!$dbman->field_exists($settings, $field)) {
            $dbman->add_field($settings, $field);
        }
        $table = new xmldb_table('quizaccess_qawana_check');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'pending');
        $table->add_field('decision', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $table->add_field('incidents', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('evidencetotal', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('evidencestored', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('tries', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lasterror', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timenextcheck', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('attemptid', XMLDB_INDEX_UNIQUE, ['attemptid']);
        $table->add_index('status_next', XMLDB_INDEX_NOTUNIQUE, ['status', 'timenextcheck']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120601, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026120900) {
        // Per-quiz proctoring configuration (profile and controls), the one each launch
        // had and the one stored with each reviewed attempt.
        global $DB;
        $dbman = $DB->get_manager();
        $field = new xmldb_field('policy', XMLDB_TYPE_TEXT, null, null, null, null, null, 'incidentpolicy');
        $table = new xmldb_table('quizaccess_qawana');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('policy', XMLDB_TYPE_TEXT, null, null, null, null, null, 'wstokenid');
        $table = new xmldb_table('quizaccess_qawana_launch');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('policy', XMLDB_TYPE_TEXT, null, null, null, null, null, 'lasterror');
        $table = new xmldb_table('quizaccess_qawana_check');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120900, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026121006) {
        // Second camera: capabilities to watch and download the side recording and the
        // "Qawana reviewer" role. A site that already has a role with that short name keeps it.
        \quizaccess_qawana\local\recordings::ensure_reviewer_role();
        upgrade_plugin_savepoint(true, 2026121006, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026121101) {
        // 0.9.2: the API URL comes prefilled; sites that never set it get the default.
        if ((string) get_config('quizaccess_qawana', 'apiurl') === '') {
            set_config('apiurl', \quizaccess_qawana\local\service_status::DEFAULT_API_URL, 'quizaccess_qawana');
        }
        upgrade_plugin_savepoint(true, 2026121101, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026121500) {
        // 0.9.4: before this version the registration code could stay saved without being used.
        // A site that has a pending code and is not linked yet tries to link with it now.
        $pending = (string) get_config('quizaccess_qawana', 'registrationcode') !== '';
        if ($pending && (string) get_config('quizaccess_qawana', 'siteid') === '') {
            require_once(__DIR__ . '/../lib.php');
            try {
                quizaccess_qawana_register_site();
            } catch (\Throwable $e) {
                set_config('lastregistrationerror', $e->getMessage(), 'quizaccess_qawana');
                set_config('registrationcode', '', 'quizaccess_qawana');
            }
        }
        upgrade_plugin_savepoint(true, 2026121500, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026121502) {
        // 0.9.5/0.9.6: the licence now says whether this site has a Qawana plan. Renew it now, so
        // the dashboard sees the new version and the quiz page applies the plan at once.
        if (\quizaccess_qawana\local\service_status::linked()) {
            try {
                \quizaccess_qawana\local\license::refresh();
            } catch (\Throwable $e) {
                // Qawana not reachable: the hourly task or the quiz page will renew it.
                debugging('Qawana licence renewal after upgrade failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        upgrade_plugin_savepoint(true, 2026121502, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026122401) {
        // 0.12.1: attempts whose app stopped are finished after 15 minutes. Only those started
        // from now on: attempts already open stay as they are.
        set_config('abandonfrom', time(), 'quizaccess_qawana');
        upgrade_plugin_savepoint(true, 2026122401, 'quizaccess', 'qawana');
    }
    return true;
}
