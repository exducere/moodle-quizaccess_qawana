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
 * Punto de partida cuando el estudiante abrió primero la app (camino C).
 *
 * La app busca la institución en el SaaS y abre esta página en el navegador
 * del sistema. Moodle pide su inicio de sesión habitual (la app nunca ve la
 * contraseña) y aquí se listan los cuestionarios con Qawana del estudiante,
 * cada uno con su botón "Open in Qawana".
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/qawana/rule.php');

require_login(null, false);

$PAGE->set_url(new moodle_url('/mod/quiz/accessrule/qawana/start.php'));
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('startpage', 'quizaccess_qawana'));
$PAGE->set_heading(get_string('startpage', 'quizaccess_qawana'));

$rows = [];
$courses = enrol_get_my_courses(['id', 'fullname']);
$required = [];
if ($courses) {
    $required = $DB->get_records_menu('quizaccess_qawana', ['required' => 1], '', 'quizid, required');
}
foreach ($courses as $course) {
    foreach (get_fast_modinfo($course)->get_instances_of('quiz') as $cm) {
        if (!$cm->uservisible || empty($required[$cm->instance])
                || !\quizaccess_qawana\local\launcher::can_launch(context_module::instance($cm->id), (int) $USER->id)) {
            continue;
        }
        // Mismo criterio que Moodle (excepciones, reglas y condiciones): si no se puede rendir
        // ahora, se dice por qué en lugar de ofrecer el botón.
        $status = \quizaccess_qawana\local\access::status($cm, (int) $USER->id);
        $rows[] = [
            format_string($course->fullname),
            html_writer::link($cm->url, $cm->get_formatted_name()),
            $status['canstart'] ? quizaccess_qawana::launch_button((int) $cm->id)
                : html_writer::div(implode('<br>', array_map('s', $status['blockedreasons'])), 'text-muted small'),
        ];
    }
}

echo $OUTPUT->header();
if (!$rows) {
    echo $OUTPUT->notification(get_string('startnoquizzes', 'quizaccess_qawana'), 'info');
} else {
    echo html_writer::tag('p', get_string('startinstructions', 'quizaccess_qawana'));
    $table = new html_table();
    $table->head = [get_string('course'), get_string('modulename', 'quiz'), ''];
    $table->data = $rows;
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
