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
 * Attempt detail in the Qawana report: incidents with their captures, and annulment.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use mod_quiz\quiz_attempt;
use quizaccess_qawana\local\annulment;
use quizaccess_qawana\local\group_access;
use quizaccess_qawana\local\page;
use quizaccess_qawana\local\report;
use quizaccess_qawana\local\ui;

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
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
    foreach ($report->visible_rows() as $r) {
        if (
            ($attemptid && (int) $r->attemptid === $attemptid)
                || ($sessionid !== '' && in_array($sessionid, array_column($r->sessions, 'session_id'), true))
        ) {
            $row = $r;
            break;
        }
    }
    $incidents = $row ? $report->incidents($row->sessions) : [];
    $events = $row ? $report->timeline($row->sessions) : [];
    $snapshots = $row ? $report->snapshots($row->sessions) : [];
} catch (moodle_exception $e) {
    $error = $e->getMessage();
    $incidents = [];
    $events = [];
    $snapshots = [];
}

// Attempt without Qawana sessions (or the service did not answer): still shown so it can be annulled.
$attempt = $row->attempt ?? ($attemptid ? $DB->get_record('quiz_attempts', ['id' => $attemptid, 'quiz' => $quiz->id]) : null);
if (!$row && !$attempt && !$error) {
    throw new moodle_exception('attemptnotfound', 'quizaccess_qawana', $reporturl);
}
$userid = (int) ($attempt->userid ?? $row->userid ?? 0);
if ($userid) {
    // Separate groups: also for attempts found without a Qawana session.
    group_access::require_access($quizobj->get_cm(), $userid);
}
$user = $row->user ?? \core_user::get_user($userid);

// Timeline like the one in the Qawana dashboard: every event in order, serious ones in
// bold, with the camera and screen photo of each incident and the room photos.
$timeline = [];
// Lab profile: minute of the exam recording where each incident can be seen, linked to the player.
$canviewrec = has_capability(quizaccess_qawana\local\recordings::capability('view'), $context);
$recattemptid = (int) ($row->attemptid ?? $attempt->id ?? 0);
$evlink = fn($session, $id) => (new moodle_url(
    '/mod/quiz/accessrule/qawana/evidence.php',
    ['cmid' => $cmid, 'session' => $session, 'id' => $id, 'attemptid' => $row->attemptid ?? 0]
))->out(false);
foreach ($events as $ev) {
    // Computer lab profile: recorded without interrupting the student (orange, not counted).
    $lab = !empty($ev->details->lab);
    $level = $lab ? 'lab' : ui::event_level($ev->severity);
    $photos = [];
    if ($ev->camera) {
        $photos[] = ['url' => $evlink($ev->session_id, $ev->camera), 'label' => get_string('timelinecamera', 'quizaccess_qawana')];
    }
    if ($ev->screen) {
        $photos[] = ['url' => $evlink($ev->session_id, $ev->screen), 'label' => get_string('timelinescreen', 'quizaccess_qawana')];
    }
    if ($ev->type === 'environment_photos') {
        foreach (['front', 'back', 'left', 'right'] as $side) {
            $photos[] = [
                'label' => get_string('space_' . $side, 'quizaccess_qawana'),
                'url' => (new moodle_url(
                    '/mod/quiz/accessrule/qawana/environment.php',
                    ['cmid' => $cmid, 'session' => $ev->session_id, 'side' => $side]
                ))->out(false),
                'space' => true,
            ];
        }
    }
    $ctx = $ev->details->context ?? null;
    $question = isset($ctx->question) ? get_string('incidentquestion', 'quizaccess_qawana', (int) $ctx->question)
        . ((($ctx->app_focused ?? null) === false) ? ' · ' . get_string('timelinenotfocused', 'quizaccess_qawana') : '') : null;
    $videoat = null;
    $videourl = null;
    // The app only sends it when the exam video is uploaded (Lab, Monitor only).
    if (isset($ev->details->video_offset_ms) && is_numeric($ev->details->video_offset_ms)) {
        $secs = max(0, (int) floor($ev->details->video_offset_ms / 1000));
        $videoat = get_string('timelinevideoat', 'quizaccess_qawana', sprintf('%d:%02d', intdiv($secs, 60), $secs % 60));
        if ($canviewrec && $recattemptid) {
            $videourl = (new moodle_url('/mod/quiz/accessrule/qawana/recording.php', [
                'cmid' => $cmid, 'attemptid' => $recattemptid, 'action' => 'view', 'source' => 'desktop',
                'at' => $secs, 'sesskey' => sesskey(),
            ]))->out(false);
        }
    }
    $note = $ev->note ?? (($ev->type === 'incident_acknowledged' && !empty($ev->details->label)) ? s($ev->details->label) : null);
    $timeline[] = [
        'time' => userdate($ev->occurred_at, get_string('strftimetime24', 'core_langconfig')),
        'fulltime' => userdate($ev->occurred_at, get_string('strftimedatetimeaccurate', 'core_langconfig')),
        'name' => ui::event_name($ev),
        'level' => $level,
        'serious' => $level === 'serious',
        'question' => $question,
        'note' => $note,
        'policy' => $lab ? get_string('timelinelab', 'quizaccess_qawana')
            : ($ev->incident && (($ev->details->policy_action ?? null) === 'log')
            ? get_string('policy_loggedonly', 'quizaccess_qawana') : null),
        'videoat' => $videoat,
        'videourl' => $videourl,
        'photos' => $photos,
        'hasphotos' => !empty($photos),
        'pending' => ($ev->incident || $lab) && $ev->pending ? get_string('evidencepending', 'quizaccess_qawana') : null,
    ];
}
$serious = count(array_filter($events, fn($e) => $e->incident && ui::event_level($e->severity) === 'serious'));
$minor = count(array_filter($events, fn($e) => $e->incident)) - $serious;

$finished = $attempt && $attempt->state === quiz_attempt::FINISHED && empty($attempt->preview);
$last = $attempt ? annulment::last((int) $attempt->id) : null;
$active = ($last && $last->action === annulment::ANNUL) ? $last : null;
$held = ($last && $last->action === annulment::HOLD) ? $last : null;
$earned = $finished ? annulment::to_grade($quiz, annulment::earned($attempt)) : null;
$current = $attempt && $attempt->sumgrades !== null ? annulment::to_grade($quiz, (float) $attempt->sumgrades) : null;
$canannul = $finished && has_capability('quizaccess/qawana:annulattempts', $context);

$history = [];
if ($attempt) {
    $actors = [];
    foreach (annulment::history((int) $attempt->id) as $h) {
        $actors[$h->actorid] ??= $h->actorid > 0 ? \core_user::get_user($h->actorid) : null;
        $history[] = [
            'kind' => $h->action,
            'action' => get_string('history_' . $h->action, 'quizaccess_qawana'),
            'actor' => $h->actorid ? ($actors[$h->actorid] ? fullname($actors[$h->actorid]) : '-')
                : get_string('actorsystem', 'quizaccess_qawana'),
            'time' => userdate($h->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
            'reason' => ui::reason($h->reason),
            'grade' => $h->grade === null ? '-' : ui::grade($quiz, (float) $h->grade),
        ];
    }
}
$stored = $attempt ? quizaccess_qawana\local\evidence_store::count($context, (int) $attempt->id) : 0;
$uploaded = 0;
foreach ($row->sessions ?? [] as $s) {
    $uploaded += (int) ($s->evidence_count ?? 0);
}
$risk = $row->risk ?? 0;

// Proctoring configuration used for the attempt (classes/local/policy.php).
$policyjson = $attempt ? $DB->get_field('quizaccess_qawana_check', 'policy', ['attemptid' => $attempt->id]) : null;
$policyrows = [];
if ($policyjson && is_array($eff = json_decode($policyjson, true))) {
    foreach (quizaccess_qawana\local\policy::summary($eff) as [$label, $value]) {
        $policyrows[] = ['label' => $label, 'value' => $value];
    }
}

// Exam room: face and ID document are registered once per student, but the room is
// photographed in every exam. The photos of this attempt's session are shown.
$space = null;
$hardware = null;
$hardwareat = 0;
foreach ($row->sessions ?? [] as $s) {
    try {
        $rep = $report->session_report($s->session_id);
    } catch (moodle_exception $e) {
        continue;
    }
    // Computer used for the attempt: the one from the most recent session that has it.
    if (!empty($rep->hardware) && (int) ($rep->created_at ?? 0) >= $hardwareat) {
        $hardware = $rep->hardware;
        $hardwareat = (int) ($rep->created_at ?? 0);
    }
    foreach ($rep->events ?? [] as $ev) {
        if (($ev->type ?? '') === 'environment_photos' && (!$space || $ev->occurred_at > $space->at)) {
            $space = (object) ['at' => (int) $ev->occurred_at, 'session' => $s->session_id];
        }
    }
}
$spacephotos = [];
if ($space) {
    foreach (['front', 'back', 'left', 'right'] as $side) {
        $spacephotos[] = [
            'label' => get_string('space_' . $side, 'quizaccess_qawana'),
            'url' => (new moodle_url(
                '/mod/quiz/accessrule/qawana/environment.php',
                ['cmid' => $cmid, 'session' => $space->session, 'side' => $side]
            ))->out(false),
        ];
    }
}

// Answer backup: a capture of each question when it changes, on leaving and on submit.
$backup = [];
$backupcount = 0;
foreach ($snapshots as $q => $list) {
    $photos = [];
    foreach ($list as $snap) {
        $reason = in_array($snap->reason, ['answer', 'leave', 'submit'], true) ? $snap->reason : 'answer';
        $caption = get_string('backupreason_' . $reason, 'quizaccess_qawana') . ' · '
            . userdate($snap->time, get_string('strftimedatetimeaccurate', 'core_langconfig'));
        $photos[] = [
            'caption' => $caption,
            'url' => $snap->evidence_id ? (new moodle_url('/mod/quiz/accessrule/qawana/evidence.php', [
                'cmid' => $cmid,
                'session' => $snap->session_id,
                'id' => $snap->evidence_id,
                'attemptid' => $row->attemptid ?? 0,
            ]))->out(false) : null,
        ];
        $backupcount++;
    }
    $backup[] = [
        'title' => $q ? get_string('backupquestion', 'quizaccess_qawana', $q) : get_string('backupnoquestion', 'quizaccess_qawana'),
        'photos' => $photos,
    ];
}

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
    'grade' => $finished ? ($held ? get_string('heldgrade', 'quizaccess_qawana', ui::grade($quiz, $earned))
        : ui::grade($quiz, $current)) : '-',
    'held' => $held !== null,
    'heldtext' => $held ? get_string(
        'heldstate',
        'quizaccess_qawana',
        userdate($held->timecreated, get_string('strftimedatetimeshort', 'core_langconfig'))
    ) : null,
    'canrelease' => $canannul && $held,
    'evidencelabel' => ($attempt && ($stored || $uploaded))
        ? get_string('evidencestoredcount', 'quizaccess_qawana', (object) ['stored' => $stored, 'total' => max($stored, $uploaded)])
        : null,
    'risk' => $risk,
    'risklevel' => $risk >= 50 ? 'serious' : ($risk > 0 ? 'minor' : 'none'),
    'timeline' => $timeline,
    'hastimeline' => !empty($timeline),
    'timelinestatus' => $serious ? 'serious' : ($minor ? 'minor' : 'none'),
    'timelinestatustext' => get_string(
        $serious ? 'timelineserious' : ($minor ? 'timelineminor' : 'timelinenone'),
        'quizaccess_qawana'
    ),
    'count' => count($incidents),
    'reviewurl' => $finished ? (new moodle_url('/mod/quiz/review.php', ['attempt' => $attempt->id]))->out(false) : null,
    'annulled' => $active !== null,
    'annulledtext' => $active ? get_string('annulledstate', 'quizaccess_qawana', (object) [
        'grade' => ui::grade($quiz, (float) $active->grade),
        'date' => userdate($active->timecreated, get_string('strftimedatetimeshort', 'core_langconfig')),
    ]) : null,
    'canannul' => $canannul && !$active,
    'canrevert' => $canannul && $active,
    'notfinished' => $attempt && !$finished && empty($attempt->preview),
    'preview' => !empty($attempt->preview),
    'action' => (new moodle_url('/mod/quiz/accessrule/qawana/annul.php'))->out(false),
    'sesskey' => sesskey(),
    'cmid' => $cmid,
    'attemptid' => $attempt->id ?? 0,
    'maxgrade' => format_float($quiz->grade, $quiz->decimalpoints, false),
    'maxgradelabel' => quiz_format_grade($quiz, $quiz->grade),
    'step' => $quiz->decimalpoints > 0 ? '0.' . str_repeat('0', $quiz->decimalpoints - 1) . '1' : '1',
    'originalgrade' => ($active || $held) ? ui::grade($quiz, $earned) : null,
    'history' => $history,
    'hashistory' => !empty($history),
    'hasspace' => !empty($spacephotos),
    'spacephotos' => $spacephotos,
    'spacetime' => $space ? userdate($space->at, get_string('strftimedatetimeshort', 'core_langconfig')) : null,
    'nospace' => empty($spacephotos) && !empty($row->sessions),
    'backup' => $backup,
    'hasbackup' => !empty($backup),
    'backupcount' => $backupcount,
    'policyrows' => $policyrows,
    'haspolicy' => !empty($policyrows),
    'hardware' => quizaccess_qawana\local\hardware::rows($hardware),
    'hashardware' => $hardware !== null,
    'nohardware' => $hardware === null && !empty($row->sessions),
];

$PAGE->requires->js_call_amd('quizaccess_qawana/attempt', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_qawana/attempt', $data);
echo $OUTPUT->footer();
