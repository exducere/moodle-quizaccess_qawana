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
use quizaccess_qawana\local\launcher;

/**
 * Lista "Mis exámenes" de la app: cuestionarios con Qawana del curso del
 * lanzamiento. Sólo funciona con el token que enter.php entregó a la app.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_exams extends external_api {

    /**
     * Sin parámetros: el curso sale del lanzamiento del token.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * @return array
     */
    public static function execute(): array {
        global $USER;
        self::validate_parameters(self::execute_parameters(), []);
        $exams = launcher::exams_for_token(optional_param('wstoken', '', PARAM_ALPHANUM), (int) $USER->id);
        if ($exams) {
            self::validate_context(\context_course::instance($exams[0]['courseid']));
        }
        return ['exams' => $exams];
    }

    /**
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'exams' => new external_multiple_structure(new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'Módulo del cuestionario'),
                'quizid' => new external_value(PARAM_INT, 'Id del cuestionario'),
                'name' => new external_value(PARAM_TEXT, 'Nombre'),
                'courseid' => new external_value(PARAM_INT, 'Curso'),
                'coursename' => new external_value(PARAM_TEXT, 'Nombre del curso'),
                'timeopen' => new external_value(PARAM_INT, 'Apertura efectiva, con excepciones (0 = sin límite)'),
                'timeclose' => new external_value(PARAM_INT, 'Cierre efectivo, con excepciones (0 = sin límite)'),
                'timelimit' => new external_value(PARAM_INT, 'Duración efectiva en segundos (0 = sin límite)'),
                'attemptsallowed' => new external_value(PARAM_INT, 'Intentos permitidos efectivos (0 = ilimitados)'),
                'attemptsused' => new external_value(PARAM_INT, 'Intentos terminados'),
                'inprogress' => new external_value(PARAM_BOOL, 'Hay un intento sin terminar'),
                'launched' => new external_value(PARAM_BOOL, 'Es el examen abierto desde Moodle (el único que se puede rendir)'),
                'preview' => new external_value(PARAM_BOOL, 'Vista previa de un docente', VALUE_DEFAULT, false),
                'canstart' => new external_value(PARAM_BOOL,
                    'Moodle deja rendirlo ahora (excepciones, reglas de acceso y condiciones de disponibilidad)'),
                'blockedreasons' => new external_multiple_structure(
                    new external_value(PARAM_TEXT, 'Motivo, tal como lo da Moodle'), 'Por qué no se puede rendir'),
                'requirespassword' => new external_value(PARAM_BOOL, 'Pide la contraseña del cuestionario'),
                'overridden' => new external_value(PARAM_BOOL, 'Tiene una excepción (override) para este usuario o su grupo'),
                'policy' => new external_value(PARAM_RAW,
                    'Configuración de la supervisión ya resuelta, en JSON (classes/local/policy.php)', VALUE_DEFAULT, ''),
            ])),
        ]);
    }
}
