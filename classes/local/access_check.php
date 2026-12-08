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

use mod_quiz\access_manager;
use mod_quiz\quiz_settings;

/**
 * El gestor de reglas de acceso de Moodle, con todas las reglas del cuestionario
 * (fechas con sus excepciones, intentos, contraseña, red, espera entre intentos…)
 * menos dos:
 *
 * - la propia de Qawana, que sólo exige estar en la app (y así no hay recursión);
 * - la de Safe Exam Browser, cuyo prevent_access() cambia el diseño de la página y
 *   puede redirigir. Se evalúa aparte en {@see access::status()} sin efectos.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access_check extends access_manager {

    /** @var bool Safe Exam Browser estaba activo en el cuestionario. */
    public $sebactive = false;

    /**
     * @param quiz_settings $quizobj cuestionario con las excepciones del usuario ya aplicadas
     * @param int $timenow
     * @param bool $canignoretimelimits
     */
    public function __construct(quiz_settings $quizobj, int $timenow, bool $canignoretimelimits) {
        parent::__construct($quizobj, $timenow, $canignoretimelimits);
        $this->sebactive = isset($this->rules['quizaccess_seb']);
        unset($this->rules['quizaccess_qawana'], $this->rules['quizaccess_seb']);
    }
}
