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
 * Servicio web que usa la app Qawana para dibujar el examen.
 *
 * La app no recibe la contraseña del estudiante: canjea un token de entrada
 * firmado por Qawana en enter.php y obtiene un token de este servicio,
 * restringido al curso del cuestionario y con vencimiento. Sólo incluye las
 * funciones que necesita para rendir un cuestionario.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'quizaccess_qawana_get_exams' => [
        'classname' => \quizaccess_qawana\external\get_exams::class,
        'description' => 'Cuestionarios con Qawana del curso del lanzamiento (lista "Mis exámenes" de la app).',
        'type' => 'read',
        'services' => ['quizaccess_qawana_app'],
    ],
];

$services = [
    'Qawana desktop app' => [
        'shortname' => 'quizaccess_qawana_app',
        'functions' => [
            'core_webservice_get_site_info',
            'quizaccess_qawana_get_exams',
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
