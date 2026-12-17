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

namespace quizaccess_qawana\local;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * Can this user attempt this quiz now? Using the same rules as Moodle's quiz page
 * (mod/quiz/view.php) and the API used by the app:
 *
 * - effective settings: user and group overrides of open and close dates, time limit,
 *   attempts and password;
 * - every access rule of the quiz (quizaccess_*): dates, number of attempts, delay between
 *   attempts, network, password, Safe Exam Browser...;
 * - the availability conditions (restrict access) of the activity and its section.
 *
 * The plugin and the app never compute these on their own: they use this.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /**
     * Quiz status for the user.
     *
     * Capability checks on the current user in Moodle's rules (for example, bypassing Safe Exam
     * Browser) use $USER: call it as the student.
     *
     * @param \cm_info|\stdClass $cm quiz course module
     * @param int $userid
     * @param int|null $now
     * @return array timeopen, timeclose, timelimit, attemptsallowed, attemptsused, inprogress,
     *     preview, canstart, blockedreasons (plain text), requirespassword, overridden
     */
    public static function status($cm, int $userid, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $quizobj = quiz_settings::create((int) $cm->instance, $userid);
        $quiz = $quizobj->get_quiz();
        $context = $quizobj->get_context();
        $preview = has_capability('mod/quiz:preview', $context, $userid);
        $canattempt = has_capability('mod/quiz:attempt', $context, $userid);
        $ignoretime = has_capability('mod/quiz:ignoretimelimits', $context, $userid, false);
        $manager = new access_check($quizobj, $now, $ignoretime);

        // Attempts as in view.php: finished (and abandoned) plus the unfinished one.
        $attempts = quiz_get_user_attempts($quiz->id, $userid, 'finished', true);
        $last = $attempts ? end($attempts) : false;
        $inprogress = false;
        $unfinished = quiz_get_user_attempt_unfinished($quiz->id, $userid);
        if ($unfinished) {
            $attempts[] = $unfinished;
            $inprogress = in_array($unfinished->state, [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE], true);
            if (!$inprogress) {
                $last = $unfinished;
            }
        }
        if (!$preview) {
            $attempts = array_filter($attempts, fn($a) => empty($a->preview));
        }
        $used = count(array_filter($attempts, fn($a) => !in_array(
            $a->state,
            [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE],
            true
        )));

        // Availability conditions of the activity and its section.
        $cminfo = get_fast_modinfo($cm->course, $userid)->get_cm($cm->id);

        $reasons = [];
        if (!$cminfo->uservisible) {
            $reasons[] = $cminfo->availableinfo
                ? \core_availability\info::format_info($cminfo->availableinfo, $cm->course)
                : get_string('notavailable', 'quizaccess_qawana');
        }
        if (!$quizobj->has_questions()) {
            $reasons[] = get_string('noquestions', 'quiz');
        }
        if (!$preview) {
            if (!$canattempt) {
                $reasons[] = get_string('nopermissiontoattempt', 'quizaccess_qawana');
            }
            if (!$inprogress) {
                $reasons = array_merge($reasons, $manager->prevent_new_attempt(count($attempts), $last));
            }
            $reasons = array_merge($reasons, $manager->prevent_access());
            if ($manager->sebactive) {
                if (!compat::seb_can_bypass($quizobj)) {
                    $reasons[] = get_string('sebincompatible', 'quizaccess_qawana');
                }
            }
        }
        $reasons = array_values(array_unique(array_filter(array_map(
            fn($r) => trim(html_to_text((string) $r, 0, false)),
            $reasons
        ))));
        // Teacher preview bypasses the rules, as in Moodle; but not missing questions.
        $canstart = $preview ? ($cminfo->uservisible && $quizobj->has_questions()) : !$reasons;

        $raw = $DB->get_record('quiz', ['id' => $quiz->id], 'timeopen, timeclose, timelimit, attempts, password', MUST_EXIST);
        $overridden = (int) $raw->timeopen !== (int) $quiz->timeopen || (int) $raw->timeclose !== (int) $quiz->timeclose
            || (int) $raw->timelimit !== (int) $quiz->timelimit || (int) $raw->attempts !== (int) $quiz->attempts
            || (string) $raw->password !== (string) $quiz->password;

        return [
            'timeopen' => (int) $quiz->timeopen,
            'timeclose' => (int) $quiz->timeclose,
            'timelimit' => (int) $quiz->timelimit,
            'attemptsallowed' => (int) $quiz->attempts,
            'attemptsused' => $used,
            'inprogress' => $inprogress,
            'preview' => $preview,
            'canstart' => $canstart,
            'blockedreasons' => $canstart ? [] : $reasons,
            'requirespassword' => (string) $quiz->password !== '',
            'overridden' => $overridden,
        ];
    }
}
