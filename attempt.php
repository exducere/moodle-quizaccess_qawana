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
 * Detalle de un intento en el reporte de Qawana: incidencias con sus capturas y anulación.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use mod_quiz\quiz_attempt;
use quizaccess_qawana\local\annulment;
use quizaccess_qawana\local\page;
use quizaccess_qawana\local\report;
use quizaccess_qawana\local\ui;

$cmid = required_param('cmid', PARAM_INT);
$attemptid = optional_param('attemptid', 0, PARAM_INT);
$sessionid = optional_param('session', '', PARAM_ALPHANUMEXT);
$quizobj = page::require_quiz($cmid);
$quiz = $quizobj->get_quiz();
$context = $quizobj->get_context();

$url = new moodle_url('/mod/quiz/accessrule/qawana/attempt.php', array_filter(['cmid' => $cmid,
    'attemptid' => $attemptid, 'session' => $sessionid]));
page::setup($quizobj, $url, get_string('attemptdetail', 'quizaccess_qawana'));
$reporturl = new moodle_url('/mod/quiz/accessrule/qawana/report.php', ['cmid' => $cmid]);

$report = new report($quizobj);
$row = null;
$error = null;
try {
    foreach ($report->rows() as $r) {
        if (($attemptid && (int) $r->attemptid === $attemptid)
                || ($sessionid !== '' && in_array($sessionid, array_column($r->sessions, 'session_id'), true))) {
            $row = $r;
            break;
        }
    }
    $incidents = $row ? $report->incidents($row->sessions) : [];
} catch (moodle_exception $e) {
    $error = $e->getMessage();
    $incidents = [];
}

// Intento sin sesiones de Qawana (o el servicio no respondió): se muestra igual para poder anular.
$attempt = $row->attempt ?? ($attemptid ? $DB->get_record('quiz_attempts', ['id' => $attemptid, 'quiz' => $quiz->id]) : null);
if (!$row && !$attempt && !$error) {
    throw new moodle_exception('attemptnotfound', 'quizaccess_qawana', $reporturl);
}
$userid = (int) ($attempt->userid ?? $row->userid ?? 0);
$user = $row->user ?? \core_user::get_user($userid);

$cards = [];
foreach ($incidents as $i => $inc) {
    $evurl = fn($id) => (new moodle_url('/mod/quiz/accessrule/qawana/evidence.php',
        ['cmid' => $cmid, 'session' => $inc->session_id, 'id' => $id]))->out(false);
    $cards[] = [
        'number' => $i + 1,
        'name' => ui::incident_name($inc->type, $inc->details),
        'level' => ui::severity_class($inc->severity),
        'severity' => get_string('severity_' . (in_array($inc->severity, ['critical', 'high', 'medium']) ? $inc->severity : 'medium'),
            'quizaccess_qawana'),
        'description' => ui::incident_description($inc),
        'time' => userdate($inc->occurred_at, get_string('strftimedatetimeaccurate', 'core_langconfig')),
        'cameraurl' => $inc->camera ? $evurl($inc->camera) : null,
        'screenurl' => $inc->screen ? $evurl($inc->screen) : null,
        'noimage' => !$inc->camera && !$inc->screen,
        'imagetext' => $inc->pending ? get_string('evidencepending', 'quizaccess_qawana')
            : ($inc->missing ? get_string('evidencemissing', 'quizaccess_qawana') : get_string('evidencenone', 'quizaccess_qawana')),
    ];
}

$finished = $attempt && $attempt->state === quiz_attempt::FINISHED && empty($attempt->preview);
$active = $attempt ? annulment::active((int) $attempt->id) : null;
$current = $attempt && $attempt->sumgrades !== null ? annulment::to_grade($quiz, (float) $attempt->sumgrades) : null;
$canannul = $finished && has_capability('quizaccess/qawana:annulattempts', $context);

$history = [];
if ($attempt) {
    $actors = [];
    foreach (annulment::history((int) $attempt->id) as $h) {
        $actors[$h->actorid] ??= \core_user::get_user($h->actorid);
        $history[] = [
            'annul' => $h->action === annulment::ANNUL,
            'action' => get_string('history_' . $h->action, 'quizaccess_qawana'),
            'actor' => $actors[$h->actorid] ? fullname($actors[$h->actorid]) : '-',
            'time' => userdate($h->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
            'reason' => format_text($h->reason, FORMAT_PLAIN),
            'grade' => $h->grade === null ? '-' : ui::grade($quiz, (float) $h->grade),
        ];
    }
}
$original = $active ? annulment::to_grade($quiz, $active->oldsumgrades === null ? null : (float) $active->oldsumgrades) : null;
$risk = $row->risk ?? 0;

$data = [
    'icons' => array_combine(array_keys(ui::ICONS), array_map([ui::class, 'icon'], array_keys(ui::ICONS))),
    'title' => get_string('attemptheading', 'quizaccess_qawana', $user ? fullname($user) : '-'),
    'reporturl' => $reporturl->out(false),
    'error' => $error,
    'fullname' => $user ? fullname($user) : '-',
    'username' => $user->username ?? '',
    'email' => $user->email ?? '',
    'attemptno' => $attempt->attempt ?? null,
    'started' => $attempt ? userdate($attempt->timestart) : null,
    'finished' => $attempt && $attempt->timefinish ? userdate($attempt->timefinish) : null,
    'state' => $attempt ? get_string('state' . $attempt->state, 'quiz') : get_string('noattempt', 'quizaccess_qawana'),
    'grade' => $finished ? ui::grade($quiz, $current) : '-',
    'risk' => $risk,
    'risklevel' => $risk >= 50 ? 'serious' : ($risk > 0 ? 'minor' : 'none'),
    'count' => count($cards),
    'cards' => $cards,
    'hascards' => !empty($cards),
    'reviewurl' => $finished ? (new moodle_url('/mod/quiz/review.php', ['attempt' => $attempt->id]))->out(false) : null,
    'annulled' => $active !== null,
    'annulledtext' => $active ? get_string('annulledstate', 'quizaccess_qawana', (object) [
        'grade' => ui::grade($quiz, (float) $active->grade),
        'date' => userdate($active->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
    ]) : null,
    'canannul' => $canannul && !$active,
    'canrevert' => $canannul && $active,
    'notfinished' => $attempt && !$finished,
    'action' => (new moodle_url('/mod/quiz/accessrule/qawana/annul.php'))->out(false),
    'sesskey' => sesskey(),
    'cmid' => $cmid,
    'attemptid' => $attempt->id ?? 0,
    'maxgrade' => format_float($quiz->grade, $quiz->decimalpoints, false),
    'maxgradelabel' => quiz_format_grade($quiz, $quiz->grade),
    'step' => $quiz->decimalpoints > 0 ? '0.' . str_repeat('0', $quiz->decimalpoints - 1) . '1' : '1',
    'originalgrade' => $active ? ui::grade($quiz, $original) : null,
    'history' => $history,
    'hashistory' => !empty($history),
];

$PAGE->requires->js_call_amd('quizaccess_qawana/attempt', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_qawana/attempt', $data);
echo $OUTPUT->footer();
