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
 * Funciones de la librería de quizaccess_qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Se ejecuta al guardar el código de registro: vincula este Moodle con el SaaS.
 *
 * Guarda site_id, el secreto del sitio y la clave pública de firma, borra el
 * código (es de un solo uso) y descarga la primera licencia.
 */
function quizaccess_qawana_register_site(): void {
    $code = trim((string) get_config('quizaccess_qawana', 'registrationcode'));
    if ($code === '') {
        return;
    }
    try {
        $client = new \quizaccess_qawana\local\api_client();
        $client->register_site($code);
        \quizaccess_qawana\local\license::refresh();
    } catch (\moodle_exception $e) {
        debugging('Qawana: no se pudo registrar el sitio: ' . $e->getMessage(), DEBUG_NORMAL);
    } finally {
        set_config('registrationcode', '', 'quizaccess_qawana');
    }
}
