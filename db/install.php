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
 * Instalación de quizaccess_qawana: trae los datos del plugin anterior.
 *
 * Hasta la versión 0.3.x el plugin se llamaba quizaccess_kawana. Si sigue
 * instalado en este Moodle, se copian sus ajustes (URL del SaaS, sitio
 * vinculado, claves públicas) y qué cuestionarios exigen la app. Los
 * lanzamientos y jti son de minutos y no se copian. Después se desinstala
 * quizaccess_kawana desde Administración > Plugins (o con
 * admin/cli/uninstall_plugins.php --plugins=quizaccess_kawana --run).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Copia los datos de quizaccess_kawana, si existe.
 *
 * @return bool
 */
function xmldb_quizaccess_qawana_install() {
    global $DB;

    $old = 'quizaccess_kawana';
    foreach (['apiurl', 'siteid', 'sitesecret', 'publickeys', 'licensetoken', 'registrationcode'] as $name) {
        $value = get_config($old, $name);
        if ($value !== false && $value !== '' && get_config('quizaccess_qawana', $name) === false) {
            set_config($name, $value, 'quizaccess_qawana');
        }
    }

    if ($DB->get_manager()->table_exists($old)) {
        foreach ($DB->get_records($old) as $row) {
            if (!$DB->record_exists('quizaccess_qawana', ['quizid' => $row->quizid])) {
                $DB->insert_record('quizaccess_qawana', ['quizid' => $row->quizid, 'required' => (int) $row->required]);
            }
        }
    }
    return true;
}
