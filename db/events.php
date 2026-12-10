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
 * Event observers of quizaccess_qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // A Moodle regrade recomputes sumgrades: the current annulment is applied again.
    [
        'eventname' => '\mod_quiz\event\attempt_regraded',
        'callback' => '\quizaccess_qawana\local\annulment::on_attempt_regraded',
    ],
    // Grading a question manually also recomputes sumgrades.
    [
        'eventname' => '\mod_quiz\event\question_manually_graded',
        'callback' => '\quizaccess_qawana\local\annulment::on_attempt_regraded',
    ],
    // Attempt submitted (4.5 grades it immediately) and graded (5.x): Qawana review and held grade.
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback' => '\quizaccess_qawana\local\review::on_attempt_finished',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_graded',
        'callback' => '\quizaccess_qawana\local\review::on_attempt_finished',
    ],
    [
        'eventname' => '\mod_quiz\event\attempt_deleted',
        'callback' => '\quizaccess_qawana\local\review::on_attempt_deleted',
    ],
];
