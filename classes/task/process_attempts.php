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
namespace quizaccess_qawana\task;

/**
 * Revisa los intentos terminados con Qawana: publica o retiene la nota según las
 * incidencias y copia las fotos de evidencia a Moodle.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_attempts extends \core\task\scheduled_task {

    /**
     * Nombre de la tarea.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskprocessattempts', 'quizaccess_qawana');
    }

    /**
     * Ejecuta la tarea.
     */
    public function execute() {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        if (!get_config('quizaccess_qawana', 'apiurl')) {
            return;
        }
        $n = \quizaccess_qawana\local\review::process_due(time());
        if ($n) {
            mtrace("Qawana: {$n} intentos revisados.");
        }
    }
}
