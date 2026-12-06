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
 * Observadores de quizaccess_qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Una recalificación de Moodle recalcula sumgrades: la anulación vigente se vuelve a aplicar.
    [
        'eventname' => '\mod_quiz\event\attempt_regraded',
        'callback' => '\quizaccess_qawana\local\annulment::on_attempt_regraded',
    ],
    // Calificar una pregunta a mano también recalcula sumgrades.
    [
        'eventname' => '\mod_quiz\event\question_manually_graded',
        'callback' => '\quizaccess_qawana\local\annulment::on_attempt_regraded',
    ],
    // Intento enviado (4.5 lo califica en el acto) y calificado (5.x): revisión con Qawana y nota retenida.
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
