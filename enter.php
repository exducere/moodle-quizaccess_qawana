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
 * Canje desde la app Qawana: token de entrada → token de servicio web.
 *
 * La app envía por POST el token "moodle_entry" (60 s, un solo uso) que le
 * dio el SaaS. Se verifica sin conexión y sólo vale para un lanzamiento que
 * este Moodle creó cuando el propio estudiante pulsó "Open in Qawana"
 * (launcher::verify_entry). A cambio se entrega un token del servicio
 * quizaccess_qawana_app, restringido al curso del cuestionario y que vence con
 * el lanzamiento. Con él la app dibuja las preguntas por la API de Moodle.
 * Ver docs/diseno-inicio-examen.md.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', true);

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\launcher;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

try {
    [$user, $launch] = launcher::verify_entry(required_param('token', PARAM_RAW_TRIMMED));
    echo json_encode(launcher::issue_ws_token($user, $launch));
} catch (moodle_exception $e) {
    http_response_code($e->errorcode === 'webservicesdisabled' ? 503 : 401);
    echo json_encode(['error' => $e->errorcode, 'message' => $e->getMessage()]);
}
