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
 * Exam room photo of an attempt (each exam has its own), only for users who can view the
 * report of this quiz. The image is stored encrypted by the Qawana biometric service; it is
 * requested with the site credentials, which never reach the browser, and is not stored in Moodle.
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
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$sessionid = required_param('session', PARAM_ALPHANUMEXT);
$side = required_param('side', PARAM_ALPHA);
$quizobj = page::require_quiz($cmid);
\core\session\manager::write_close();

if (!in_array($side, ['front', 'back', 'left', 'right'], true)) {
    throw new moodle_exception('environmentnotfound', 'quizaccess_qawana');
}
$client = new api_client();
// The session must belong to this quiz and to a student the user may see (separate groups).
(new report($quizobj, $client))->visible_session_report($sessionid);
$bytes = $client->get_environment($sessionid, $side);

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="qawana-espacio-' . $side . '.jpg"');
echo $bytes;
