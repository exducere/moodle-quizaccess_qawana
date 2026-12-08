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
 * Actualizaciones de la base de datos de quizaccess_qawana.
 *
 * El plugin nació con este nombre en la versión 2026120400; los pasos del
 * antiguo quizaccess_kawana ya están en install.xml. Los datos de un
 * quizaccess_kawana instalado se copian en db/install.php.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Actualiza el esquema.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_quizaccess_qawana_upgrade($oldversion) {
    if ($oldversion < 2026120402) {
        // La 0.4.1 traía la URL de descarga vacía; desde la 0.4.2 el valor por
        // omisión es el sitio de Qawana. Sólo se rellena si sigue vacía.
        if (trim((string) get_config('quizaccess_qawana', 'downloadurl')) === '') {
            set_config('downloadurl', 'https://kawana.app/', 'quizaccess_qawana');
        }
        upgrade_plugin_savepoint(true, 2026120402, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026120600) {
        // Historial de anulaciones de intentos (reportes de Qawana en Moodle).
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
        // Qué hacer con la nota cuando el intento tiene incidencias (por omisión, retenerla
        // hasta que el docente revise) y revisión automática de cada intento, con copia de
        // sus fotos en Moodle.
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
    if ($oldversion < 2026120607) {
        // Casen (2026-12-06): el instalador se descarga de https://download.qawana.app/.
        // Sólo se cambian los valores por omisión anteriores; una URL propia de la institución se respeta.
        $current = strtolower(rtrim(trim((string) get_config('quizaccess_qawana', 'downloadurl')), '/'));
        $old = ['', 'https://kawana.app', 'http://kawana.app', 'https://qawana.app', 'https://dashboard.qawana.app/descargar'];
        if (in_array($current, $old, true)) {
            set_config('downloadurl', 'https://download.qawana.app/', 'quizaccess_qawana');
        }
        upgrade_plugin_savepoint(true, 2026120607, 'quizaccess', 'qawana');
    }
    if ($oldversion < 2026120900) {
        // Casen (2026-12-08): configuración de la supervisión por cuestionario (perfil y controles),
        // la que tuvo cada lanzamiento y la que quedó en cada intento revisado.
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
    return true;
}
