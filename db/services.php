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
 * Web service used by the Qawana app to render the exam, and the AJAX functions of the plugin pages.
 *
 * The app never receives the student's password: it exchanges an entry token signed
 * by Qawana in enter.php and gets a token for this service, restricted to the quiz
 * course and with an expiry. It only includes the functions needed to attempt a quiz.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_qawana_get_exams' => [
        'classname' => \quizaccess_qawana\external\get_exams::class,
        'description' => 'Qawana quizzes in the course of the launch ("My exams" list of the app).',
        'type' => 'read',
        'services' => ['quizaccess_qawana_app'],
    ],
    'quizaccess_qawana_renew_access' => [
        'classname' => \quizaccess_qawana\external\renew_access::class,
        'description' => 'More time for the access of the app during an open attempt.',
        'type' => 'write',
        'services' => ['quizaccess_qawana_app'],
    ],
    'quizaccess_qawana_get_launch_status' => [
        'classname' => \quizaccess_qawana\external\get_launch_status::class,
        'description' => 'Whether the app has used the code shown to the student or the attempt has finished.',
        'type' => 'read',
        'ajax' => true,
    ],
    'quizaccess_qawana_get_identity_status' => [
        'classname' => \quizaccess_qawana\external\get_identity_status::class,
        'description' => 'How far the early biometric registration started by the user is.',
        'type' => 'read',
        'ajax' => true,
    ],
];

$services = [
    'Qawana desktop app' => [
        'shortname' => 'quizaccess_qawana_app',
        'functions' => [
            'core_webservice_get_site_info',
            'quizaccess_qawana_get_exams',
            'quizaccess_qawana_renew_access',
            'mod_quiz_get_quizzes_by_courses',
            'mod_quiz_view_quiz',
            'mod_quiz_get_quiz_access_information',
            'mod_quiz_get_user_attempts',
            'mod_quiz_start_attempt',
            'mod_quiz_get_attempt_access_information',
            'mod_quiz_get_attempt_data',
            'mod_quiz_view_attempt',
            'mod_quiz_save_attempt',
            'mod_quiz_get_attempt_summary',
            'mod_quiz_process_attempt',
        ],
        'restrictedusers' => 0,
        'enabled' => 1,
        'downloadfiles' => 1,
        'uploadfiles' => 0,
    ],
];
