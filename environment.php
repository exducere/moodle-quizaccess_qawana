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
 * Foto del espacio del examen de un intento (cada examen tiene las suyas), sólo para
 * quien puede ver el reporte de este cuestionario. La imagen vive cifrada en el
 * servicio biométrico de Qawana; se pide con las credenciales del sitio, que nunca
 * llegan al navegador, y no se guarda en Moodle.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\api_client;
use quizaccess_qawana\local\page;
use quizaccess_qawana\local\report;

$cmid = required_param('cmid', PARAM_INT);
$sessionid = required_param('session', PARAM_ALPHANUMEXT);
$side = required_param('side', PARAM_ALPHA);
$quizobj = page::require_quiz($cmid);
\core\session\manager::write_close();

if (!in_array($side, ['front', 'back', 'left', 'right'], true)) {
    throw new moodle_exception('environmentnotfound', 'quizaccess_qawana');
}
$client = new api_client();
// La sesión tiene que ser de este cuestionario (session_report lo comprueba).
(new report($quizobj, $client))->session_report($sessionid);
$bytes = $client->get_environment($sessionid, $side);

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="qawana-espacio-' . $side . '.jpg"');
echo $bytes;
