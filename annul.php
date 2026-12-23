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
 * Annuls an attempt, reverts its annulment or releases its held grade (forms of the attempt detail).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use core\output\notification;
use quizaccess_qawana\local\annulment;
use quizaccess_qawana\local\group_access;
use quizaccess_qawana\local\page;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$attemptid = required_param('attemptid', PARAM_INT);
$op = required_param('op', PARAM_ALPHA);
$quizobj = page::require_quiz($cmid, 'quizaccess/qawana:annulattempts');
require_sesskey();
if (!data_submitted()) {
    throw new moodle_exception('invalidrequest');
}

$back = new moodle_url('/mod/quiz/accessrule/qawana/attempt.php', ['cmid' => $cmid, 'attemptid' => $attemptid]);
$attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'quiz' => $quizobj->get_quizid()], '*', MUST_EXIST);
group_access::require_access($quizobj->get_cm(), (int) $attempt->userid);
$reason = required_param('reason', PARAM_TEXT);

try {
    if ($op === annulment::ANNUL) {
        $raw = trim(optional_param('grade', '0', PARAM_RAW_TRIMMED));
        $grade = $raw === '' ? 0.0 : unformat_float($raw, true);
        if ($grade === false || $grade === null) {
            throw new moodle_exception('gradeoutofrange', 'quizaccess_qawana', '', format_float($quizobj->get_quiz()->grade, 2));
        }
        annulment::annul($quizobj, $attempt, (float) $grade, $reason);
        $message = get_string('annulled', 'quizaccess_qawana');
    } else if ($op === annulment::REVERT) {
        annulment::revert($quizobj, $attempt, $reason);
        $message = get_string('reverted', 'quizaccess_qawana');
    } else if ($op === annulment::RELEASE) {
        annulment::release($quizobj, $attempt, $reason);
        $message = get_string('released', 'quizaccess_qawana');
    } else {
        throw new moodle_exception('invalidrequest');
    }
} catch (moodle_exception $e) {
    redirect($back, $e->getMessage(), null, notification::NOTIFY_ERROR);
}
redirect($back, $message, null, notification::NOTIFY_SUCCESS);
