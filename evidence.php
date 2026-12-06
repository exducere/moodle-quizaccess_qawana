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
 * Imagen de evidencia de una incidencia: se pide al servicio de Qawana con las
 * credenciales del sitio (que nunca llegan al navegador) y sólo para quien puede
 * ver el reporte de este cuestionario.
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
$evidenceid = required_param('id', PARAM_ALPHANUMEXT);
$quizobj = page::require_quiz($cmid);
\core\session\manager::write_close();

// La evidencia debe ser de una sesión de este cuestionario.
$client = new api_client();
$rep = (new report($quizobj, $client))->session_report($sessionid);
$found = false;
foreach ($rep->evidence ?? [] as $ev) {
    if ($ev->evidence_id === $evidenceid && !empty($ev->uploaded)) {
        $found = true;
        break;
    }
}
if (!$found) {
    throw new moodle_exception('evidencenotfound', 'quizaccess_qawana');
}
$bytes = $client->get_evidence($evidenceid);

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="qawana-' . $evidenceid . '.jpg"');
echo $bytes;
