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
 * Regla de acceso: el cuestionario sólo se puede rendir dentro de la app Qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use quizaccess_qawana\local\launcher;
use quizaccess_qawana\local\license;

/**
 * Exige la app de escritorio Qawana y una licencia vigente de la institución.
 */
class quizaccess_qawana extends access_rule_base {

    /**
     * Crea la regla sólo si el cuestionario la tiene activada.
     *
     * @param quiz_settings $quizobj
     * @param int $timenow
     * @param bool $canignoretimelimits
     * @return self|null
     */
    public static function make(quiz_settings $quizobj, $timenow, $canignoretimelimits) {
        if (empty($quizobj->get_quiz()->qawanarequired)) {
            return null;
        }
        return new self($quizobj, $timenow);
    }

    /**
     * Sección propia «Qawana Proctoring» en los ajustes del cuestionario (como la de Safe Exam
     * Browser), con todas las opciones de Qawana del cuestionario.
     *
     * @param mod_quiz_mod_form $quizform
     * @param MoodleQuickForm $mform
     */
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        global $DB;
        // Los elementos se insertan antes de «Restricciones extra sobre los intentos», donde Moodle
        // pone las reglas de acceso, para que queden en su propia sección plegable.
        $before = $mform->elementExists('security') ? 'security' : null;
        $add = function (HTML_QuickForm_element $el) use ($mform, $before) {
            return $before ? $mform->insertElementBefore($el, $before) : $mform->addElement($el);
        };
        $add($mform->createElement('header', 'qawanaheader', get_string('qawanaheader', 'quizaccess_qawana')));
        $add($mform->createElement('static', 'qawanaintro', '',
            html_writer::div(get_string('qawanaheader_intro', 'quizaccess_qawana'), 'text-muted')));

        $add($mform->createElement('selectyesno', 'qawanarequired', get_string('qawanarequired', 'quizaccess_qawana')));
        $mform->addHelpButton('qawanarequired', 'qawanarequired', 'quizaccess_qawana');
        $mform->setDefault('qawanarequired', 0);

        $add($mform->createElement('select', 'qawanaincidentpolicy', get_string('incidentpolicy', 'quizaccess_qawana'), [
            \quizaccess_qawana\local\review::POLICY_HOLD => get_string('incidentpolicy_hold', 'quizaccess_qawana'),
            \quizaccess_qawana\local\review::POLICY_ANNUL => get_string('incidentpolicy_annul', 'quizaccess_qawana'),
            \quizaccess_qawana\local\review::POLICY_NONE => get_string('incidentpolicy_none', 'quizaccess_qawana'),
        ]));
        $mform->addHelpButton('qawanaincidentpolicy', 'incidentpolicy', 'quizaccess_qawana');
        $mform->setDefault('qawanaincidentpolicy', \quizaccess_qawana\local\review::POLICY_HOLD);
        $mform->hideIf('qawanaincidentpolicy', 'qawanarequired', 'eq', 0);

        self::add_policy_fields($quizform, $mform, $add);

        // Accesos directos: reporte del cuestionario (si ya existe) y ajustes generales del sitio.
        $links = [];
        $cm = $quizform->get_coursemodule();
        if ($cm && has_capability('quizaccess/qawana:viewreports', context_module::instance($cm->id))) {
            $links[] = html_writer::link(new moodle_url('/mod/quiz/accessrule/qawana/report.php', ['cmid' => $cm->id]),
                get_string('reportbutton', 'quizaccess_qawana'));
        }
        if (has_capability('moodle/site:config', context_system::instance())) {
            $links[] = html_writer::link(new moodle_url('/admin/settings.php', ['section' => 'modsettingsquizcatqawana']),
                get_string('qawanasitesettings', 'quizaccess_qawana'));
        }
        if ($links) {
            $add($mform->createElement('static', 'qawanalinks', '', implode(' · ', $links)));
        }

        // Abierta si el cuestionario ya usa Qawana.
        $instance = $quizform->get_instance();
        if ($instance && $DB->get_field('quizaccess_qawana', 'required', ['quizid' => $instance])) {
            $mform->setExpanded('qawanaheader', true);
        }
    }

    /**
     * Configuración de la supervisión (Casen, 2026-12-08): perfil y controles uno por uno.
     * Lo que la institución fijó se muestra como texto y no se puede cambiar.
     *
     * @param mod_quiz_mod_form $quizform
     * @param MoodleQuickForm $mform
     * @param callable $add inserta un elemento en la sección de Qawana
     */
    protected static function add_policy_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform, callable $add): void {
        global $DB;
        $policy = \quizaccess_qawana\local\policy::class;
        $instance = $quizform->get_instance();
        $json = $instance ? $DB->get_field('quizaccess_qawana', 'policy', ['quizid' => $instance]) : null;
        $saved = $policy::decode($json ?: null);
        $locked = $policy::site_locked();
        $hide = function (string $name) use ($mform) {
            $mform->hideIf($name, 'qawanarequired', 'eq', 0);
        };

        $add($mform->createElement('static', 'qawanapolicyintro', get_string('policy_heading', 'quizaccess_qawana'),
            html_writer::div(get_string('policy_intro', 'quizaccess_qawana'), 'text-muted')));
        $hide('qawanapolicyintro');

        $profiles = [];
        foreach ($policy::PROFILES as $p) {
            $profiles[$p] = get_string('policy_profile_' . $p, 'quizaccess_qawana');
        }
        $add($mform->createElement('select', 'qawanaprofile', get_string('policy_profile', 'quizaccess_qawana'), $profiles));
        $mform->addHelpButton('qawanaprofile', 'policy_profile', 'quizaccess_qawana');
        $mform->setDefault('qawanaprofile', $saved['profile']);
        $hide('qawanaprofile');

        foreach (array_keys($policy::controls()) as $key) {
            $name = 'qawanap_' . $key;
            $label = get_string('policy_' . $key, 'quizaccess_qawana');
            if (array_key_exists($key, $locked)) {
                $add($mform->createElement('static', $name, $label,
                    s($policy::value_label($key, $locked[$key])) . ' · ' .
                    html_writer::span(get_string('policy_locked', 'quizaccess_qawana'), 'text-muted')));
            } else {
                $add($mform->createElement('select', $name, $label,
                    ['' => get_string('policy_fromprofile', 'quizaccess_qawana')] + $policy::choices($key)));
                if (array_key_exists($key, $saved['overrides'])) {
                    $v = $saved['overrides'][$key];
                    $mform->setDefault($name, is_bool($v) ? (int) $v : $v);
                }
            }
            $hide($name);
        }

        // Objetos permitidos: según el perfil o elegidos uno por uno (el celular nunca).
        $label = get_string('policy_allowed_objects', 'quizaccess_qawana');
        if (array_key_exists('allowed_objects', $locked)) {
            $add($mform->createElement('static', 'qawanap_objects_mode', $label,
                s($policy::value_label('allowed_objects', $locked['allowed_objects'])) . ' · ' .
                html_writer::span(get_string('policy_locked', 'quizaccess_qawana'), 'text-muted')));
            $hide('qawanap_objects_mode');
        } else {
            $add($mform->createElement('select', 'qawanap_objects_mode', $label, [
                '' => get_string('policy_fromprofile', 'quizaccess_qawana'),
                'custom' => get_string('policy_objects_custom', 'quizaccess_qawana'),
            ]));
            $mform->addHelpButton('qawanap_objects_mode', 'policy_allowed_objects', 'quizaccess_qawana');
            $custom = array_key_exists('allowed_objects', $saved['overrides']);
            $mform->setDefault('qawanap_objects_mode', $custom ? 'custom' : '');
            $hide('qawanap_objects_mode');
            foreach ($policy::OBJECTS as $o) {
                $name = 'qawanap_obj_' . $o;
                $add($mform->createElement('advcheckbox', $name, '', get_string('policy_object_' . $o, 'quizaccess_qawana')));
                $mform->setDefault($name, $custom && in_array($o, $saved['overrides']['allowed_objects'], true) ? 1 : 0);
                $mform->hideIf($name, 'qawanap_objects_mode', 'neq', 'custom');
                $hide($name);
            }
        }
    }

    /**
     * Configuración de la supervisión enviada en el formulario: perfil y controles cambiados.
     *
     * @param stdClass $quiz datos del formulario
     * @return string JSON para quizaccess_qawana.policy
     */
    protected static function policy_from_form($quiz): string {
        $policy = \quizaccess_qawana\local\policy::class;
        $profile = isset($quiz->qawanaprofile) ? (string) $quiz->qawanaprofile : $policy::site_default_profile();
        $overrides = [];
        foreach (array_keys($policy::controls()) as $key) {
            $field = 'qawanap_' . $key;
            if (isset($quiz->$field) && $quiz->$field !== '') {
                $overrides[$key] = $quiz->$field;
            }
        }
        if (($quiz->qawanap_objects_mode ?? '') === 'custom') {
            $overrides['allowed_objects'] = array_values(array_filter($policy::OBJECTS,
                fn($o) => !empty($quiz->{'qawanap_obj_' . $o})));
        }
        return $policy::encode($profile, $overrides);
    }

    /**
     * Guarda el ajuste del cuestionario.
     *
     * @param stdClass $quiz
     */
    public static function save_settings($quiz) {
        global $DB;
        $required = empty($quiz->qawanarequired) ? 0 : 1;
        $policy = \quizaccess_qawana\local\review::POLICY_HOLD;
        if (isset($quiz->qawanaincidentpolicy)
                && in_array((int) $quiz->qawanaincidentpolicy, \quizaccess_qawana\local\review::POLICIES, true)) {
            $policy = (int) $quiz->qawanaincidentpolicy;
        }
        // Sin los campos de supervisión en el formulario (p. ej. una copia de seguridad) se conserva lo guardado.
        $supervision = isset($quiz->qawanaprofile) ? self::policy_from_form($quiz) : null;
        $existing = $DB->get_record('quizaccess_qawana', ['quizid' => $quiz->id]);
        if ($existing) {
            $existing->required = $required;
            $existing->incidentpolicy = $policy;
            if ($supervision !== null) {
                $existing->policy = $supervision;
            }
            $DB->update_record('quizaccess_qawana', $existing);
        } else if ($required) {
            $DB->insert_record('quizaccess_qawana', (object) ['quizid' => $quiz->id, 'required' => 1,
                'incidentpolicy' => $policy, 'policy' => $supervision]);
        }
    }

    /**
     * Borra el ajuste cuando se borra el cuestionario.
     *
     * @param stdClass $quiz
     */
    public static function delete_settings($quiz) {
        global $DB;
        $DB->delete_records('quizaccess_qawana', ['quizid' => $quiz->id]);
    }

    /**
     * SQL para cargar el ajuste junto con el cuestionario.
     *
     * @param int $quizid
     * @return array
     */
    public static function get_settings_sql($quizid) {
        return [
            'qawana.required AS qawanarequired, qawana.incidentpolicy AS qawanaincidentpolicy, qawana.policy AS qawanapolicy',
            'LEFT JOIN {quizaccess_qawana} qawana ON qawana.quizid = quiz.id',
            [],
        ];
    }

    /**
     * Bloquea el intento si la licencia no está vigente o si no se está en la app.
     *
     * @return string|false
     */
    public function prevent_access() {
        if (!license::current_allows_exams()) {
            return get_string('licenseinactive', 'quizaccess_qawana');
        }
        global $USER;
        // Sólo la app Qawana, con el token de servicio web de su lanzamiento.
        if (!launcher::ws_request_allowed((int) $USER->id, (int) $this->quizobj->get_cmid())) {
            if (launcher::is_preview($this->quizobj->get_context(), (int) $USER->id)) {
                // El botón de vista previa ya está en la descripción del cuestionario.
                return get_string('requiresapp', 'quizaccess_qawana');
            }
            // Si Moodle tampoco deja rendirlo ahora (cerrado, sin intentos, otra regla), sus
            // propios mensajes lo explican: no se ofrece el botón de Qawana.
            $cm = $this->quizobj->get_cm();
            if (!\quizaccess_qawana\local\access::status($cm, (int) $USER->id, $this->timenow)['canstart']) {
                return get_string('requiresapp', 'quizaccess_qawana');
            }
            return get_string('requiresapp', 'quizaccess_qawana') . ' ' . self::launch_button($this->quizobj->get_cmid());
        }
        return false;
    }

    /**
     * Botón "Abrir en Qawana": formulario POST con sesskey hacia launch.php.
     *
     * @param int $cmid
     * @param string|null $label texto del botón (por omisión «Abrir en Qawana»)
     * @param string $class clases del botón
     * @return string HTML
     */
    public static function launch_button(int $cmid, ?string $label = null,
            string $class = 'btn btn-primary'): string {
        $url = new moodle_url('/mod/quiz/accessrule/qawana/launch.php');
        return html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cmid', 'value' => $cmid]) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
            html_writer::tag('button', $label ?? get_string('openinapp', 'quizaccess_qawana'),
                ['type' => 'submit', 'class' => $class]) .
            html_writer::end_tag('form');
    }

    /**
     * Texto que se muestra en la página del cuestionario.
     *
     * @return string
     */
    public function description() {
        $messages = [];
        $context = $this->quizobj->get_context();
        if (has_capability('quizaccess/qawana:viewreports', $context)) {
            // Docentes: acceso al reporte de incidencias y capturas de Qawana.
            $url = new moodle_url('/mod/quiz/accessrule/qawana/report.php', ['cmid' => $this->quizobj->get_cmid()]);
            $messages[] = html_writer::link($url,
                \quizaccess_qawana\local\ui::icon('shield') . html_writer::span(get_string('reportbutton', 'quizaccess_qawana')),
                ['class' => 'btn qawana-report-btn']);
        }
        global $USER;
        if (launcher::is_preview($context, (int) $USER->id)) {
            // Docentes y administradores: rendir el examen en Qawana como vista previa.
            $messages[] = html_writer::div(
                self::launch_button($this->quizobj->get_cmid(), get_string('previewbutton', 'quizaccess_qawana'),
                    'btn btn-primary qawana-preview-btn') .
                html_writer::div(get_string('previewbutton_help', 'quizaccess_qawana'), 'qawana-small text-muted mt-1'),
                'qawana-preview');
        }
        $messages[] = get_string('ruledescription', 'quizaccess_qawana');
        if (!has_capability('quizaccess/qawana:viewreports', $context)) {
            // Estudiantes: pueden adelantar su registro biométrico (rostro y cédula) con el teléfono.
            $back = new moodle_url('/mod/quiz/view.php', ['id' => $this->quizobj->get_cmid()]);
            $messages[] = html_writer::link(
                new moodle_url('/mod/quiz/accessrule/qawana/identity.php', ['returnurl' => $back->out_as_local_url(false)]),
                get_string('identitylink', 'quizaccess_qawana'), ['class' => 'qawana-identity-link']);
        }
        return $messages;
    }
}
