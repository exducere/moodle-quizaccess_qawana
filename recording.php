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
 * "Watch" or "Download" a recording of an attempt: the side recording (second camera, source
 * "phone") or the exam recording of the computer (Lab profile, source "desktop").
 *
 * Checks the capability in this quiz, asks the Qawana service for a single-use 60 s token
 * using the site credentials (which never reach the browser) and redirects to the player or
 * the download of the recordings service. Opened in a new tab from the report.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\api_client;
use quizaccess_qawana\local\group_access;
use quizaccess_qawana\local\page;
use quizaccess_qawana\local\recordings;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$attemptid = required_param('attemptid', PARAM_INT);
$action = optional_param('action', 'view', PARAM_ALPHA);
if (!in_array($action, recordings::ACTIONS, true)) {
    $action = 'view';
}
$source = optional_param('source', 'phone', PARAM_ALPHA);
// Second of the video to start at (incident of the Lab profile); only for "view".
$at = optional_param('at', 0, PARAM_INT);
if (!in_array($source, recordings::SOURCES, true)) {
    $source = 'phone';
}

$quizobj = page::require_quiz($cmid, recordings::capability($action));
require_sesskey();
$attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'quiz' => $quizobj->get_quizid()], 'id, userid', MUST_EXIST);
group_access::require_access($quizobj->get_cm(), (int) $attempt->userid);
\core\session\manager::write_close();

$access = (new api_client())->create_recording_access((int) $attempt->id, (int) $USER->id, $action, $source);
$target = (string) ($access->url ?? '');
// Only the player or the download of the service (http only on a local development setup).
$pattern = '@^(https://[^/\s?#]+|http://(localhost|127\.0\.0\.1)(:\d+)?)/(ver|descargar)\?t=[A-Za-z0-9._~-]+$@';
if (!preg_match($pattern, $target)) {
    throw new moodle_exception('recordingunavailable', 'quizaccess_qawana');
}
$url = new moodle_url($target);
if ($action === 'view' && $at > 0) {
    $url->param('at', $at);
}
redirect($url);
