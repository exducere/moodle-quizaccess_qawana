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
 * Start the exam in Qawana: three steps shown as cards (copy the code, download
 * Qawana, open Qawana).
 *
 * GET shows the steps with the "Generate code" button; POST (with sesskey) creates
 * the launch in the service and shows the QW-XXXX-XXXX code and the qawana:// link.
 * The app is not opened automatically: if it is not installed, the browser would
 * show an error before the student can download it.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\access;
use quizaccess_qawana\local\launcher;
use quizaccess_qawana\local\license;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
// Students (attempt) or teachers and administrators (preview).
if (!launcher::can_launch($context, (int) $USER->id)) {
    require_capability('mod/quiz:attempt', $context);
}
if (!launcher::quiz_requires_qawana((int) $cm->instance)) {
    throw new moodle_exception(
        'qawananotenabled',
        'quizaccess_qawana',
        new moodle_url('/mod/quiz/view.php', ['id' => $cmid])
    );
}
$preview = launcher::is_preview($context, (int) $USER->id);

$PAGE->set_url(new moodle_url('/mod/quiz/accessrule/qawana/launch.php', ['cmid' => $cmid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('startpage', 'quizaccess_qawana'));
$PAGE->set_heading($course->fullname);

if (!license::current_allows_exams()) {
    throw new moodle_exception('licenseinactive', 'quizaccess_qawana');
}

require_once($CFG->dirroot . '/mod/quiz/accessrule/qawana/rule.php');

$data = [
    'logo' => $OUTPUT->image_url('logo', 'quizaccess_qawana')->out(false),
    'quizname' => format_string($cm->name),
    'downloadurl' => trim((string) get_config('quizaccess_qawana', 'downloadurl')),
    'preview' => $preview,
];

// Same decision as Moodle: overrides, quiz access rules and availability
// conditions. If Moodle does not allow the attempt now, no code is created.
$status = access::status($cm, (int) $USER->id);
// No Qawana plan assigned to this Moodle site, or it expired (previews are still allowed).
$planblock = $preview ? null : \quizaccess_qawana\local\service_status::plan_blocked();
if ($planblock) {
    $status = ['canstart' => false, 'blockedreasons' => [get_string($planblock, 'quizaccess_qawana')]];
}
if (!$status['canstart']) {
    $data['blocked'] = true;
    $data['reasons'] = array_map(fn($r) => ['text' => $r], $status['blockedreasons']);
    $data['backurl'] = (new moodle_url('/mod/quiz/view.php', ['id' => $cmid]))->out(false);
} else if (!data_submitted() || !confirm_sesskey()) {
    // GET: a link or a prefetch must not create launches; a click is required.
    $data['generateform'] = quizaccess_qawana::launch_button(
        $cmid,
        get_string($preview ? 'previewgenerate' : 'generatecode', 'quizaccess_qawana'),
        'btn btn-primary qawana-btn'
    );
} else {
    try {
        $launch = launcher::create($cm, (int) $USER->id);
    } catch (moodle_exception $e) {
        // Free trial limit, licence no longer active (e.g. the trial ended) or no current Qawana
        // plan for this site: a clear message instead of an error page.
        $clear = ['trialexamlimit', 'licenseinactive', 'sitewithoutplan', 'planexpired', 'planexhausted'];
        if (!in_array($e->errorcode, $clear, true)) {
            throw $e;
        }
        // Remember it, so the quiz page stops offering the button.
        $codes = array_flip(\quizaccess_qawana\local\service_status::PLAN_BLOCKS);
        if (isset($codes[$e->errorcode])) {
            \quizaccess_qawana\local\service_status::save_plan_block($codes[$e->errorcode]);
        }
        $launch = null;
        $data['blocked'] = true;
        $data['reasons'] = [['text' => $e->getMessage()]];
        $data['backurl'] = (new moodle_url('/mod/quiz/view.php', ['id' => $cmid]))->out(false);
    }
}
if (!empty($launch)) {
    $data['code'] = $launch->code;
    $data['expires'] = userdate((int) $launch->code_expires_at, get_string('strftimetime', 'langconfig'));
    $data['launchurl'] = $launch->launch_url;
    // The page goes back to the quiz start when the app uses the code or the attempt finishes.
    if (!empty($launch->launchid)) {
        $PAGE->requires->js_call_amd('quizaccess_qawana/launchstatus', 'init', [
            (int) $launch->launchid,
            (new moodle_url('/mod/quiz/view.php', ['id' => $cmid]))->out(false),
        ]);
    }
    $data['againform'] = quizaccess_qawana::launch_button(
        $cmid,
        get_string('launchagain', 'quizaccess_qawana'),
        'btn btn-link p-0 qawana-link'
    );
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_qawana/launch', $data);
echo $OUTPUT->footer();
