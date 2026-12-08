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
 * Empezar el examen en Qawana: tres pasos en tarjetas (copiar el código,
 * descargar Qawana, abrir Qawana).
 *
 * GET muestra los pasos con el botón «Generar código»; POST (con sesskey) crea
 * el lanzamiento en el SaaS y muestra el código QW-XXXX-XXXX y el enlace
 * qawana://. No se abre la app sola: si no está instalada, el navegador
 * mostraría un error antes de que el estudiante la descargue.
 * Ver docs/diseno-inicio-examen.md.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use quizaccess_qawana\local\access;
use quizaccess_qawana\local\launcher;
use quizaccess_qawana\local\license;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
// Estudiantes (rendir) o docentes y administradores (vista previa).
if (!launcher::can_launch($context, (int) $USER->id)) {
    require_capability('mod/quiz:attempt', $context);
}
$preview = launcher::is_preview($context, (int) $USER->id);

$PAGE->set_url(new moodle_url('/mod/quiz/accessrule/qawana/launch.php', ['cmid' => $cmid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('startpage', 'quizaccess_qawana'));
$PAGE->set_heading($course->fullname);

if (!license::current_allows_exams()) {
    throw new moodle_exception('licenseinactive', 'quizaccess_qawana');
}

require_once($CFG->dirroot . '/mod/quiz/accessrule/qawana/rule.php');

$data = [
    'logo' => $OUTPUT->image_url('logo', 'quizaccess_qawana')->out(false),
    'quizname' => format_string($cm->name),
    'downloadurl' => trim((string) get_config('quizaccess_qawana', 'downloadurl')),
    'preview' => $preview,
];

// Lo mismo que decide Moodle: excepciones (overrides), reglas de acceso del cuestionario y
// condiciones de disponibilidad. Si Moodle no deja rendirlo ahora, no se crea el código.
$status = access::status($cm, (int) $USER->id);
if (!$status['canstart']) {
    $data['blocked'] = true;
    $data['reasons'] = array_map(fn($r) => ['text' => $r], $status['blockedreasons']);
    $data['backurl'] = (new moodle_url('/mod/quiz/view.php', ['id' => $cmid]))->out(false);
} else if (!data_submitted() || !confirm_sesskey()) {
    // GET: un enlace o una precarga no crean lanzamientos; hace falta pulsar.
    $data['generateform'] = quizaccess_qawana::launch_button($cmid,
        get_string($preview ? 'previewgenerate' : 'generatecode', 'quizaccess_qawana'), 'btn btn-primary qawana-btn');
} else {
    $launch = launcher::create($cm, (int) $USER->id);
    $data['code'] = $launch->code;
    $data['expires'] = userdate((int) $launch->code_expires_at, get_string('strftimetime', 'langconfig'));
    $data['launchurl'] = $launch->launch_url;
    $data['againform'] = quizaccess_qawana::launch_button($cmid,
        get_string('launchagain', 'quizaccess_qawana'), 'btn btn-link p-0 qawana-link');
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_qawana/launch', $data);
echo $OUTPUT->footer();
