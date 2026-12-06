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

use mod_quiz\quiz_settings;

/**
 * Arranque común de las páginas del reporte: cuestionario, permisos y diseño.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {

    /**
     * Carga el cuestionario, exige sesión, el permiso y que Qawana esté activo en él.
     *
     * @param int $cmid
     * @param string $capability
     * @return quiz_settings
     */
    public static function require_quiz(int $cmid, string $capability = 'quizaccess/qawana:viewreports'): quiz_settings {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quizobj = quiz_settings::create_for_cmid($cmid);
        require_login($quizobj->get_course(), false, $quizobj->get_cm());
        require_capability($capability, $quizobj->get_context());
        if (empty($quizobj->get_quiz()->qawanarequired)) {
            throw new \moodle_exception('qawananotenabled', 'quizaccess_qawana',
                new \moodle_url('/mod/quiz/view.php', ['id' => $cmid]));
        }
        return $quizobj;
    }

    /**
     * Prepara $PAGE dentro del cuestionario.
     *
     * @param quiz_settings $quizobj
     * @param \moodle_url $url
     * @param string $title
     */
    public static function setup(quiz_settings $quizobj, \moodle_url $url, string $title): void {
        global $PAGE;
        $PAGE->set_url($url);
        $PAGE->set_cm($quizobj->get_cm(), $quizobj->get_course());
        $PAGE->set_context($quizobj->get_context());
        $PAGE->set_pagelayout('incourse');
        $PAGE->set_title(format_string($quizobj->get_quiz_name()) . ' - ' . $title);
        $PAGE->set_heading(format_string($quizobj->get_course()->fullname));
        $PAGE->activityheader->set_description('');
        $PAGE->navbar->add(get_string('reporttitle', 'quizaccess_qawana'),
            new \moodle_url('/mod/quiz/accessrule/qawana/report.php', ['cmid' => $quizobj->get_cmid()]));
    }

    /**
     * Fecha «aaaa-mm-dd» del formulario de filtros → medianoche en la zona del usuario.
     *
     * @param string $value
     * @return int 0 si está vacía o no es válida
     */
    public static function parse_date(string $value): int {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return 0;
        }
        return make_timestamp((int) $m[1], (int) $m[2], (int) $m[3]);
    }
}
