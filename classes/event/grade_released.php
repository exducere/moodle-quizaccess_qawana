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

namespace quizaccess_qawana\event;

use mod_quiz\quiz_settings;

/**
 * Se publicó la nota retenida de un intento tras revisar sus incidencias de Qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_released extends \core\event\base {

    /**
     * Crea el evento desde la fila del historial.
     *
     * @param quiz_settings $quizobj
     * @param \stdClass $row fila de quizaccess_qawana_annul
     * @return self
     */
    public static function create_from_row(quiz_settings $quizobj, \stdClass $row): self {
        return self::create(($row->actorid ? [] : ['userid' => 0]) + [
            'context' => $quizobj->get_context(),
            'objectid' => $row->attemptid,
            'relateduserid' => $row->userid,
            'other' => [
                'quizid' => (int) $row->quizid,
                'historyid' => (int) $row->id,
                'grade' => $row->grade === null ? null : (float) $row->grade,
            ],
        ]);
    }

    /**
     * Datos fijos del evento.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'quiz_attempts';
    }

    /**
     * Nombre del evento.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventgradereleased', 'quizaccess_qawana');
    }

    /**
     * Descripción para los registros.
     *
     * @return string
     */
    public function get_description() {
        $grade = $this->other['grade'] === null ? '-' : format_float($this->other['grade'], 2);
        $who = $this->userid ? "El usuario con id '$this->userid'" : 'Qawana (automático)';
        return "{$who} publicó la nota {$grade} del intento con id '$this->objectid' del usuario con id '$this->relateduserid' (cuestionario con id de módulo '$this->contextinstanceid').";
    }

    /**
     * Enlace al detalle del intento en el reporte de Qawana.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/quiz/accessrule/qawana/attempt.php',
            ['cmid' => $this->contextinstanceid, 'attemptid' => $this->objectid]);
    }

    /**
     * Validación de los datos.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('Falta relateduserid.');
        }
        if (!isset($this->other['quizid'])) {
            throw new \coding_exception('Falta other[quizid].');
        }
    }

    /**
     * Correspondencia de ids al restaurar copias de seguridad.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'quiz_attempts', 'restore' => 'quiz_attempt'];
    }

    /**
     * Correspondencia de otros ids.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'quiz', 'restore' => 'quiz'], 'historyid' => \core\event\base::NOT_MAPPED];
    }
}
