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
 * Qawana report for a quiz: totals, filters and one row per proctored attempt.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\group_access;
use quizaccess_qawana\local\page;
use quizaccess_qawana\local\report;
use quizaccess_qawana\local\ui;

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$quizobj = page::require_quiz($cmid);
$quiz = $quizobj->get_quiz();

$filters = [
    'q' => optional_param('q', '', PARAM_TEXT),
    'type' => optional_param('type', '', PARAM_ALPHANUMEXT),
    'min' => optional_param('min', 0, PARAM_INT),
    'only' => optional_param('only', 0, PARAM_BOOL),
    'fromdate' => optional_param('from', '', PARAM_RAW_TRIMMED),
    'todate' => optional_param('to', '', PARAM_RAW_TRIMMED),
    'attempt' => optional_param('attempt', 0, PARAM_INT),
    'status' => optional_param('status', '', PARAM_ALPHA),
    'sort' => optional_param('sort', 'desc', PARAM_ALPHA) === 'asc' ? 'asc' : 'desc',
];
$filters['from'] = page::parse_date($filters['fromdate']);
$filters['to'] = page::parse_date($filters['todate']);
$pagenum = optional_param('page', 0, PARAM_INT);
$perpage = 50;

$params = array_filter(['cmid' => $cmid, 'q' => $filters['q'], 'type' => $filters['type'], 'min' => $filters['min'],
    'only' => $filters['only'], 'from' => $filters['from'] ? $filters['fromdate'] : '',
    'to' => $filters['to'] ? $filters['todate'] : '', 'attempt' => $filters['attempt'], 'status' => $filters['status'],
    'sort' => $filters['sort'] === 'asc' ? 'asc' : '']);
$url = new moodle_url('/mod/quiz/accessrule/qawana/report.php', $params);
page::setup($quizobj, $url, get_string('reporttitle', 'quizaccess_qawana'));

$error = null;
$rows = [];
try {
    $rows = (new report($quizobj))->visible_rows();
} catch (moodle_exception $e) {
    $error = $e->getMessage();
}
$totals = report::totals($rows);
$filtered = report::filter($rows, $filters);
$canannul = has_capability('quizaccess/qawana:annulattempts', $quizobj->get_context());

// Side recording (second camera): "Watch" and "Download" per attempt, depending on capabilities.
$canviewrec = has_capability('quizaccess/qawana:viewrecordings', $quizobj->get_context());
$candownloadrec = has_capability('quizaccess/qawana:downloadrecordings', $quizobj->get_context());
// Exam recording of the computer (Lab profile): same capabilities, its own column.
$withrecording = [];
$withexamrecording = [];
if ($canviewrec || $candownloadrec) {
    $quizpolicyjson = $DB->get_field('quizaccess_qawana', 'policy', ['quizid' => $quiz->id]) ?: null;
    $withrecording = quizaccess_qawana\local\recordings::attempts_with_recording($rows, $quizpolicyjson);
    $withexamrecording = quizaccess_qawana\local\recordings::attempts_with_recording($rows, $quizpolicyjson, 'desktop');
}
$recordingurl = fn(int $attemptid, string $action, string $source = 'phone') => (new moodle_url(
    '/mod/quiz/accessrule/qawana/recording.php',
    ['cmid' => $cmid, 'attemptid' => $attemptid, 'action' => $action, 'source' => $source, 'sesskey' => sesskey()]
))->out(false);

// Incident types present in the quiz, for the filter.
$typecounts = [];
foreach ($rows as $r) {
    foreach ($r->types as $t => $n) {
        $typecounts[$t] = ($typecounts[$t] ?? 0) + $n;
    }
}
$types = [];
foreach (array_keys($typecounts) as $t) {
    $types[] = ['value' => $t, 'name' => ui::incident_name($t), 'selected' => $filters['type'] === $t];
}
usort($types, fn($a, $b) => strcmp($a['name'], $b['name']));

$items = [];
foreach (array_slice($filtered, $pagenum * $perpage, $perpage) as $r) {
    $chips = [];
    foreach (array_slice($r->types, 0, 3, true) as $t => $n) {
        $chips[] = ['name' => ui::incident_name($t), 'count' => $n > 1 ? $n : null];
    }
    $attempt = $r->attempt;
    $grade = $attempt ? quizaccess_qawana\local\annulment::to_grade(
        $quiz,
        $attempt->sumgrades === null ? null : (float) $attempt->sumgrades
    ) : null;
    $items[] = [
        'fullname' => $r->user ? fullname($r->user) : get_string('unknownuser', 'quizaccess_qawana', $r->userid),
        'email' => $r->user->email ?? '',
        'attemptno' => $attempt->attempt ?? null,
        'noattempt' => !$attempt,
        'inprogress' => $attempt && $attempt->state !== mod_quiz\quiz_attempt::FINISHED,
        'count' => $r->incident_count,
        'level' => $r->serious > 0 ? 'serious' : ($r->incident_count > 0 ? 'minor' : 'none'),
        'chips' => $chips,
        'more' => max(0, count($r->types) - 3),
        'grade' => $attempt && $attempt->state === mod_quiz\quiz_attempt::FINISHED && $grade !== null
            ? ui::grade($quiz, $grade) : '-',
        'annulled' => ($r->annul->action ?? '') === quizaccess_qawana\local\annulment::ANNUL,
        'held' => ($r->annul->action ?? '') === quizaccess_qawana\local\annulment::HOLD,
        'preview' => !empty($r->preview),
        'reviewed' => !empty($r->reviewed),
        'date' => userdate($r->time, get_string('strftimedatetimeshort', 'core_langconfig')),
        'detailurl' => $attempt ? (new moodle_url(
            '/mod/quiz/accessrule/qawana/attempt.php',
            ['cmid' => $cmid, 'attemptid' => $attempt->id]
        ))->out(false)
            : (new moodle_url(
                '/mod/quiz/accessrule/qawana/attempt.php',
                ['cmid' => $cmid, 'session' => $r->sessions[0]->session_id]
            ))->out(false),
        'reviewurl' => $attempt && $attempt->state === mod_quiz\quiz_attempt::FINISHED
            ? (new moodle_url('/mod/quiz/review.php', ['attempt' => $attempt->id]))->out(false) : null,
        'recording' => $attempt && !empty($withrecording[$attempt->id]),
        'recviewurl' => $attempt && $canviewrec ? $recordingurl((int) $attempt->id, 'view') : null,
        'recdownloadurl' => $attempt && $candownloadrec ? $recordingurl((int) $attempt->id, 'download') : null,
        'examrecording' => $attempt && !empty($withexamrecording[$attempt->id]),
        'examviewurl' => $attempt && $canviewrec ? $recordingurl((int) $attempt->id, 'view', 'desktop') : null,
        'examdownloadurl' => $attempt && $candownloadrec ? $recordingurl((int) $attempt->id, 'download', 'desktop') : null,
    ];
}

$sorturl = new moodle_url($url, ['sort' => $filters['sort'] === 'asc' ? '' : 'asc', 'page' => 0]);
$hasfilters = $filters['q'] !== '' || $filters['type'] || $filters['min'] || $filters['only'] || $filters['from']
    || $filters['to'] || $filters['attempt'] || $filters['status'];
$data = [
    'title' => get_string('reportheading', 'quizaccess_qawana', format_string($quizobj->get_quiz_name())),
    'icons' => array_combine(array_keys(ui::ICONS), array_map([ui::class, 'icon'], array_keys(ui::ICONS))),
    'error' => $error,
    'totals' => $totals,
    'withincidentslabel' => $totals['withincidents'] . '/' . $totals['monitored'],
    'action' => (new moodle_url('/mod/quiz/accessrule/qawana/report.php'))->out(false),
    'cmid' => $cmid,
    'f' => $filters + ['minvalue' => $filters['min'] ?: '', 'attemptvalue' => $filters['attempt'] ?: '',
        'statusannulled' => $filters['status'] === 'annulled', 'statusvalid' => $filters['status'] === 'valid',
        'statusheld' => $filters['status'] === 'held',
        'sortasc' => $filters['sort'] === 'asc'],
    'filtersopen' => $hasfilters,
    'types' => $types,
    'clearurl' => (new moodle_url('/mod/quiz/accessrule/qawana/report.php', ['cmid' => $cmid]))->out(false),
    'sorturl' => $sorturl->out(false),
    'rows' => $items,
    'hasrows' => !empty($items),
    'shown' => count($filtered),
    'canannul' => $canannul,
    'showrecordings' => !empty($withrecording),
    'showexamrecordings' => !empty($withexamrecording),
    'backurl' => (new moodle_url('/mod/quiz/view.php', ['id' => $cmid]))->out(false),
];

echo $OUTPUT->header();
if (group_access::without_groups($quizobj->get_cm())) {
    // Separate groups and the teacher is in none: say why the report is empty.
    echo $OUTPUT->notification(get_string('notingroup'), \core\output\notification::NOTIFY_WARNING);
}
echo $OUTPUT->render_from_template('quizaccess_qawana/report', $data);
echo $OUTPUT->paging_bar(count($filtered), $pagenum, $perpage, $url);
echo $OUTPUT->footer();
