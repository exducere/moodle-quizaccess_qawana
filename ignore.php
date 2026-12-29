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
 * Ignores an incident of the timeline (form of the attempt detail).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use core\output\notification;
use quizaccess_qawana\local\ignored;
use quizaccess_qawana\local\page;
use quizaccess_qawana\local\report;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$attemptid = optional_param('attemptid', 0, PARAM_INT);
$sessionid = required_param('session', PARAM_ALPHANUMEXT);
$type = required_param('type', PARAM_ALPHANUMEXT);
$occurredat = required_param('occurredat', PARAM_INT);
$ordinal = required_param('ordinal', PARAM_INT);
$anchor = optional_param('anchor', '', PARAM_ALPHANUMEXT);
$quizobj = page::require_quiz($cmid, ignored::CAPABILITY);
// It is done from the report: the user must also be able to see it.
require_capability('quizaccess/qawana:viewreports', $quizobj->get_context());
require_sesskey();
if (!data_submitted()) {
    throw new moodle_exception('invalidrequest');
}
$reason = required_param('reason', PARAM_TEXT);

$back = new moodle_url('/mod/quiz/accessrule/qawana/attempt.php', ['cmid' => $cmid]
    + ($attemptid ? ['attemptid' => $attemptid] : ['session' => $sessionid]));
try {
    $created = ignored::ignore($quizobj, new report($quizobj), $sessionid, $type, $occurredat, $ordinal, $reason);
} catch (moodle_exception $e) {
    redirect($back, $e->getMessage(), null, notification::NOTIFY_ERROR);
}
if ($anchor !== '') {
    // Back to the same place of the timeline: reviewing one incident after another.
    $back->set_anchor($anchor);
}
redirect(
    $back,
    get_string($created ? 'incidentignored' : 'incidentalreadyignored', 'quizaccess_qawana'),
    null,
    $created ? notification::NOTIFY_SUCCESS : notification::NOTIFY_INFO
);
