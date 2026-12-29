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

namespace quizaccess_qawana\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_qawana\local\directory;
use quizaccess_qawana\local\launcher;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * "My exams" list of the app: Qawana quizzes in the course of the launch.
 * Only works with the token that enter.php gave the app.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_exams extends external_api {
    /**
     * No parameters: the course comes from the token's launch.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Returns the exam list and the student summary for the app.
     *
     * @return array
     */
    public static function execute(): array {
        global $DB, $USER;
        self::validate_parameters(self::execute_parameters(), []);
        $token = optional_param('wstoken', '', PARAM_ALPHANUM);
        $exams = launcher::exams_for_token($token, (int) $USER->id);
        // The token issued by enter.php is restricted to the course of its launch: validate that context.
        $contextid = $exams ? \context_course::instance($exams[0]['courseid'])->id
            : (int) $DB->get_field('external_tokens', 'contextid', ['token' => $token]);
        self::validate_context($contextid ? \context::instance_by_id($contextid) : \context_system::instance());
        // Pre-exam summary: student's first name, last name and, unless the administrator
        // turned off "Send username and email", the email (the app shows a dash without it).
        $student = [
            'firstname' => (string) $USER->firstname,
            'lastname' => (string) $USER->lastname,
            'email' => directory::enabled() ? (string) $USER->email : '',
        ];
        return ['exams' => $exams, 'student' => $student];
    }

    /**
     * Describes the returned data.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'exams' => new external_multiple_structure(new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'Quiz course module'),
                'quizid' => new external_value(PARAM_INT, 'Quiz id'),
                'name' => new external_value(PARAM_TEXT, 'Quiz name'),
                'courseid' => new external_value(PARAM_INT, 'Course id'),
                'coursename' => new external_value(PARAM_TEXT, 'Course name'),
                'timeopen' => new external_value(PARAM_INT, 'Effective open time, with overrides (0 = no limit)'),
                'timeclose' => new external_value(PARAM_INT, 'Effective close time, with overrides (0 = no limit)'),
                'timelimit' => new external_value(PARAM_INT, 'Effective time limit in seconds (0 = no limit)'),
                'attemptsallowed' => new external_value(PARAM_INT, 'Effective attempts allowed (0 = unlimited)'),
                'attemptsused' => new external_value(PARAM_INT, 'Finished attempts'),
                'inprogress' => new external_value(PARAM_BOOL, 'There is an unfinished attempt'),
                'resumeminutes' => new external_value(
                    PARAM_INT,
                    'Minutes to reopen an unfinished attempt before Moodle finishes it',
                    VALUE_DEFAULT,
                    0
                ),
                'launched' => new external_value(PARAM_BOOL, 'The exam opened from Moodle (the only one that can be attempted)'),
                'preview' => new external_value(PARAM_BOOL, 'Teacher preview', VALUE_DEFAULT, false),
                'canstart' => new external_value(
                    PARAM_BOOL,
                    'Moodle allows attempting it now (overrides, access rules and availability conditions)'
                ),
                'blockedreasons' => new external_multiple_structure(
                    new external_value(PARAM_TEXT, 'Reason, as given by Moodle'),
                    'Why it cannot be attempted'
                ),
                'requirespassword' => new external_value(PARAM_BOOL, 'Requires the quiz password'),
                'overridden' => new external_value(PARAM_BOOL, 'Has an override for this user or their group'),
                'policy' => new external_value(
                    PARAM_RAW,
                    'Resolved proctoring configuration, as JSON (classes/local/policy.php)',
                    VALUE_DEFAULT,
                    ''
                ),
            ])),
            'student' => new external_single_structure([
                'firstname' => new external_value(PARAM_TEXT, 'First name'),
                'lastname' => new external_value(PARAM_TEXT, 'Last name'),
                'email' => new external_value(PARAM_RAW_TRIMMED, 'Email address'),
            ], 'Student taking the exam (pre-exam summary)', VALUE_OPTIONAL),
        ]);
    }
}
