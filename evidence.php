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
 * Evidence photo of an incident or audio of its question, only for users who can view the report of this quiz.
 * The copy stored in Moodle is served; if it is not there yet, it is requested from the
 * Qawana service with the site credentials (which never reach the browser) and stored in Moodle.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\api_client;
use quizaccess_qawana\local\evidence_store;
use quizaccess_qawana\local\group_access;
use quizaccess_qawana\local\page;
use quizaccess_qawana\local\report;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$sessionid = required_param('session', PARAM_ALPHANUMEXT);
$evidenceid = required_param('id', PARAM_ALPHANUMEXT);
$attemptid = optional_param('attemptid', 0, PARAM_INT);
$quizobj = page::require_quiz($cmid);
$context = $quizobj->get_context();
\core\session\manager::write_close();

$attempt = $attemptid ? $DB->get_record('quiz_attempts', ['id' => $attemptid, 'quiz' => $quizobj->get_quizid()]) : null;
if ($attempt) {
    group_access::require_access($quizobj->get_cm(), (int) $attempt->userid);
}
$file = $attempt ? evidence_store::get($context, (int) $attempt->id, $evidenceid) : null;

if (!$file) {
    $client = new api_client();
    // The session may belong to another student than the attempt: it is checked too.
    $rep = (new report($quizobj, $client))->visible_session_report($sessionid);
    $found = false;
    // The audio comes in its own list: versions before 0.15.0 treat everything in "evidence" as photos.
    foreach (array_merge($rep->evidence ?? [], $rep->audio ?? []) as $ev) {
        if ($ev->evidence_id === $evidenceid && !empty($ev->uploaded)) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        throw new moodle_exception('evidencenotfound', 'quizaccess_qawana');
    }
    if ($attempt && (int) ($rep->moodle_user_id ?? $attempt->userid) === (int) $attempt->userid) {
        // First time it is viewed: it is stored in Moodle next to the attempt.
        $file = evidence_store::fetch($context, $attempt, $evidenceid, $client);
    } else {
        $bytes = $client->get_evidence($evidenceid);
        $extension = evidence_store::extension($bytes) ?? 'jpg';
        header('Content-Type: ' . evidence_store::TYPES[$extension]);
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="qawana-' . evidence_store::filename($evidenceid, $extension) . '"');
        echo $bytes;
        exit;
    }
}

send_stored_file($file, 3600, 0, false, ['filename' => 'qawana-' . $file->get_filename(), 'cacheability' => 'private']);
