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
 * Access rule: the quiz can only be attempted inside the Qawana app.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\local\access_rule_base;
use mod_quiz\quiz_settings;
use quizaccess_qawana\local\launcher;
use quizaccess_qawana\local\license;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below (access_rule_base, quiz_settings).
\quizaccess_qawana\local\compat::aliases();

/**
 * Requires the Qawana desktop app and a valid licence for the institution.
 */
class quizaccess_qawana extends access_rule_base {
    /**
     * Creates the rule only if the quiz has it enabled.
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
     * Own "Qawana proctoring" section in the quiz settings (like Safe Exam Browser's), with
     * all the Qawana options of the quiz.
     *
     * @param mod_quiz_mod_form $quizform
     * @param MoodleQuickForm $mform
     */
    public static function add_settings_form_fields(mod_quiz_mod_form $quizform, MoodleQuickForm $mform) {
        global $DB;
        // The elements are inserted before "Extra restrictions on attempts", where Moodle
        // places the access rules, so they get their own collapsible section.
        $before = $mform->elementExists('security') ? 'security' : null;
        $add = function (HTML_QuickForm_element $el) use ($mform, $before) {
            return $before ? $mform->insertElementBefore($el, $before) : $mform->addElement($el);
        };
        $add($mform->createElement('header', 'qawanaheader', get_string('qawanaheader', 'quizaccess_qawana')));
        $add($mform->createElement(
            'static',
            'qawanaintro',
            '',
            html_writer::div(get_string('qawanaheader_intro', 'quizaccess_qawana'), 'text-muted')
        ));
        // Not linked, free trial ended or licence inactive: say it here, where the teacher decides.
        $notices = \quizaccess_qawana\local\service_status::render_notices(
            has_capability('moodle/site:config', context_system::instance())
        );
        if ($notices !== '') {
            $add($mform->createElement('static', 'qawananotices', '', $notices));
        }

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

        // Shortcuts: the quiz report (if the quiz exists) and the site settings.
        $links = [];
        $cm = $quizform->get_coursemodule();
        if ($cm && has_capability('quizaccess/qawana:viewreports', context_module::instance($cm->id))) {
            $links[] = html_writer::link(
                new moodle_url('/mod/quiz/accessrule/qawana/report.php', ['cmid' => $cm->id]),
                get_string('reportbutton', 'quizaccess_qawana')
            );
        }
        if (has_capability('moodle/site:config', context_system::instance())) {
            $links[] = html_writer::link(
                new moodle_url('/admin/settings.php', ['section' => 'modsettingsquizcatqawana']),
                get_string('qawanasitesettings', 'quizaccess_qawana')
            );
        }
        if ($links) {
            $add($mform->createElement('static', 'qawanalinks', '', implode(' · ', $links)));
        }

        // Expanded if the quiz already uses Qawana.
        $instance = $quizform->get_instance();
        if ($instance && $DB->get_field('quizaccess_qawana', 'required', ['quizid' => $instance])) {
            $mform->setExpanded('qawanaheader', true);
        }
    }

    /**
     * A quiz cannot start requiring Qawana while this site is not linked: students would only
     * find a blocked quiz. Quizzes that already required it keep their setting.
     *
     * @param array $errors
     * @param array $data
     * @param array $files
     * @param mod_quiz_mod_form $quizform
     * @return array
     */
    public static function validate_settings_form_fields(array $errors, array $data, $files, mod_quiz_mod_form $quizform) {
        global $DB;
        if (empty($data['qawanarequired']) || \quizaccess_qawana\local\service_status::linked()) {
            return $errors;
        }
        $instance = $quizform->get_instance();
        if ($instance && $DB->get_field('quizaccess_qawana', 'required', ['quizid' => $instance])) {
            return $errors;
        }
        $errors['qawanarequired'] = get_string('error_notlinked', 'quizaccess_qawana');
        return $errors;
    }

    /**
     * Proctoring configuration: profile and individual controls.
     * Whatever the institution locked is shown as text and cannot be changed.
     *
     * @param mod_quiz_mod_form $quizform
     * @param MoodleQuickForm $mform
     * @param callable $add inserts an element in the Qawana section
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

        $add($mform->createElement(
            'static',
            'qawanapolicyintro',
            get_string('policy_heading', 'quizaccess_qawana'),
            html_writer::div(get_string('policy_intro', 'quizaccess_qawana'), 'text-muted')
        ));
        $hide('qawanapolicyintro');

        $profiles = [];
        foreach ($policy::PROFILES as $p) {
            $profiles[$p] = get_string('policy_profile_' . $p, 'quizaccess_qawana');
        }
        $add($mform->createElement('select', 'qawanaprofile', get_string('policy_profile', 'quizaccess_qawana'), $profiles));
        $mform->addHelpButton('qawanaprofile', 'policy_profile', 'quizaccess_qawana');
        $mform->setDefault('qawanaprofile', $saved['profile']);
        $hide('qawanaprofile');

        // Monitor only: what needs a camera or a microphone does not apply and is not shown.
        $monitor = function (string $name) use ($mform) {
            $mform->hideIf($name, 'qawanaprofile', 'eq', 'monitor');
        };

        // Several choices (allowed objects, instructions): from the profile or chosen one by one.
        $list = function (string $key) use ($add, $mform, $policy, $locked, $saved, $hide, $monitor) {
            $list = $policy::LISTS[$key];
            $mode = $list['mode'];
            $label = get_string('policy_' . $key, 'quizaccess_qawana');
            if (in_array($key, $policy::MONITOR_HIDDEN, true)) {
                $monitor($mode);
            }
            if (array_key_exists($key, $locked)) {
                $add($mform->createElement(
                    'static',
                    $mode,
                    $label,
                    s($policy::value_label($key, $locked[$key])) . ' · ' .
                    html_writer::span(get_string('policy_locked', 'quizaccess_qawana'), 'text-muted')
                ));
                $hide($mode);
                return;
            }
            $add($mform->createElement('select', $mode, $label, [
                '' => get_string('policy_fromprofile', 'quizaccess_qawana'),
                'custom' => get_string($list['custom'], 'quizaccess_qawana'),
            ]));
            $mform->addHelpButton($mode, 'policy_' . $key, 'quizaccess_qawana');
            $custom = array_key_exists($key, $saved['overrides']);
            $mform->setDefault($mode, $custom ? 'custom' : '');
            $hide($mode);
            // Until the teacher chooses, the boxes show what the profile uses.
            $checked = $custom ? $saved['overrides'][$key] : $policy::profile_values($saved['profile'])[$key];
            foreach ($list['options'] as $o) {
                $name = $list['field'] . $o;
                $add($mform->createElement('advcheckbox', $name, '', get_string($list['string'] . $o, 'quizaccess_qawana')));
                $mform->setDefault($name, in_array($o, $checked, true) ? 1 : 0);
                $mform->hideIf($name, $mode, 'neq', 'custom');
                $hide($name);
                if ($key !== 'instructions' || !in_array($o, $policy::MONITOR_INSTRUCTIONS, true)) {
                    $monitor($name);
                }
            }
        };

        // By section (Before the exam, People and voice, Environment, Identity, Computer and internet, During the exam).
        foreach ($policy::groups() as $group => $keys) {
            $add($mform->createElement(
                'static',
                'qawanapgroup_' . $group,
                '',
                html_writer::tag('h5', get_string('policy_group_' . $group, 'quizaccess_qawana'), ['class' => 'mt-3 mb-0'])
            ));
            $hide('qawanapgroup_' . $group);
            if (!array_diff($keys, $policy::MONITOR_HIDDEN)) {
                $monitor('qawanapgroup_' . $group);
            }
            foreach ($keys as $key) {
                if (isset($policy::LISTS[$key])) {
                    $list($key);
                    continue;
                }
                $name = 'qawanap_' . $key;
                $label = get_string('policy_' . $key, 'quizaccess_qawana');
                if (array_key_exists($key, $locked)) {
                    $add($mform->createElement(
                        'static',
                        $name,
                        $label,
                        s($policy::value_label($key, $locked[$key])) . ' · ' .
                        html_writer::span(get_string('policy_locked', 'quizaccess_qawana'), 'text-muted')
                    ));
                } else {
                    $add($mform->createElement(
                        'select',
                        $name,
                        $label,
                        ['' => get_string('policy_fromprofile', 'quizaccess_qawana')] + $policy::choices($key)
                    ));
                    if (array_key_exists($key, $saved['overrides'])) {
                        $v = $saved['overrides'][$key];
                        $mform->setDefault($name, is_bool($v) ? (int) $v : $v);
                    }
                    $withhelp = ['space_photos', 'second_camera', 'recording', 'incidents', 'apps_during', 'vm_remote'];
                    if (in_array($key, $withhelp, true)) {
                        $mform->addHelpButton($name, 'policy_' . $key, 'quizaccess_qawana');
                    }
                }
                $hide($name);
                // The recording is also fixed with that profile (the exam screen).
                if ($key === 'recording' || in_array($key, $policy::MONITOR_HIDDEN, true)) {
                    $monitor($name);
                }
            }
        }
    }

    /**
     * Proctoring configuration submitted in the form: profile and changed controls.
     *
     * @param stdClass $quiz form data
     * @return string JSON for quizaccess_qawana.policy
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
        foreach ($policy::LISTS as $key => $list) {
            if (($quiz->{$list['mode']} ?? '') === 'custom') {
                $overrides[$key] = array_values(array_filter(
                    $list['options'],
                    fn($o) => !empty($quiz->{$list['field'] . $o})
                ));
            }
        }
        return $policy::encode($profile, $overrides);
    }

    /**
     * Saves the quiz setting.
     *
     * @param stdClass $quiz
     */
    public static function save_settings($quiz) {
        global $DB;
        $required = empty($quiz->qawanarequired) ? 0 : 1;
        $policy = \quizaccess_qawana\local\review::POLICY_HOLD;
        if (
            isset($quiz->qawanaincidentpolicy)
                && in_array((int) $quiz->qawanaincidentpolicy, \quizaccess_qawana\local\review::POLICIES, true)
        ) {
            $policy = (int) $quiz->qawanaincidentpolicy;
        }
        // Without the proctoring fields in the form (e.g. a backup restore) the stored value is kept.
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
     * Deletes the setting when the quiz is deleted.
     *
     * @param stdClass $quiz
     */
    public static function delete_settings($quiz) {
        global $DB;
        $DB->delete_records('quizaccess_qawana', ['quizid' => $quiz->id]);
    }

    /**
     * SQL to load the setting together with the quiz.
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
     * Blocks the attempt if the licence is not valid or the request is not from the app.
     *
     * @return string|false
     */
    public function prevent_access() {
        if (!license::current_allows_exams()) {
            return get_string('licenseinactive', 'quizaccess_qawana');
        }
        global $USER;
        // Only the Qawana app, with the web service token of its launch.
        if (!launcher::ws_request_allowed((int) $USER->id, (int) $this->quizobj->get_cmid())) {
            if (launcher::is_preview($this->quizobj->get_context(), (int) $USER->id)) {
                // The Qawana panel in the description already says the quiz is taken in the app and has
                // the preview button: here only a line that does not repeat it.
                return get_string('requiresapp_preview', 'quizaccess_qawana');
            }
            // If Moodle does not allow the attempt now either (closed, no attempts left, another rule),
            // its own messages explain why: the Qawana button is not offered.
            $cm = $this->quizobj->get_cm();
            if (!\quizaccess_qawana\local\access::status($cm, (int) $USER->id, $this->timenow)['canstart']) {
                return get_string('requiresapp', 'quizaccess_qawana');
            }
            // No Qawana plan assigned to this site (or it expired): no button, a clear message.
            // The Qawana panel of the description shows why, in a red box.
            if (\quizaccess_qawana\local\service_status::plan_blocked() !== null) {
                return get_string('requiresapp', 'quizaccess_qawana');
            }
            return get_string('requiresapp', 'quizaccess_qawana') . ' ' . self::launch_button($this->quizobj->get_cmid());
        }
        return false;
    }

    /**
     * "Open in Qawana" button: POST form with sesskey to launch.php.
     *
     * @param int $cmid
     * @param string|null $label button text (default "Open in Qawana")
     * @param string $class button classes
     * @return string HTML
     */
    public static function launch_button(
        int $cmid,
        ?string $label = null,
        string $class = 'btn btn-primary'
    ): string {
        $url = new moodle_url('/mod/quiz/accessrule/qawana/launch.php');
        return html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'cmid', 'value' => $cmid]) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
            html_writer::tag(
                'button',
                $label ?? get_string('openinapp', 'quizaccess_qawana'),
                ['type' => 'submit', 'class' => $class]
            ) .
            html_writer::end_tag('form');
    }

    /**
     * Text shown on the quiz page.
     *
     * @return string
     */
    public function description() {
        global $OUTPUT, $USER;
        $context = $this->quizobj->get_context();
        $staff = has_capability('quizaccess/qawana:viewreports', $context);
        $preview = launcher::is_preview($context, (int) $USER->id);
        // Students: Qawana cannot be used on this site now (no plan, licence not active...).
        $blocked = $staff ? null : \quizaccess_qawana\local\service_status::student_block();

        // Exams with the "Monitor only" profile use neither the camera nor the biometric check.
        $camera = \quizaccess_qawana\local\policy::uses_camera(
            \quizaccess_qawana\local\policy::effective($this->quizobj->get_quiz()->qawanapolicy ?? null)
        );

        // A single branded panel: status (and profile, for teachers), buttons and the preview note.
        $status = get_string($blocked ? 'quizpanel_unavailable' : 'quizpanel_status', 'quizaccess_qawana');
        if ($staff || $preview) {
            $profile = \quizaccess_qawana\local\policy::decode($this->quizobj->get_quiz()->qawanapolicy ?? null)['profile'];
            $status .= ' · ' . get_string(
                'quizpanel_profile',
                'quizaccess_qawana',
                get_string('policy_profile_' . $profile, 'quizaccess_qawana')
            );
        }
        $head = html_writer::div(
            html_writer::empty_tag('img', ['src' => $OUTPUT->image_url('logo', 'quizaccess_qawana')->out(false),
                'alt' => 'Qawana', 'class' => 'qawana-quizpanel-logo']) .
            html_writer::span(
                html_writer::span('', 'qawana-quizpanel-dot') . s($status),
                'qawana-quizpanel-status' . ($blocked ? ' qawana-quizpanel-status-off' : '')
            ),
            'qawana-quizpanel-head'
        );

        $body = '';
        if ($blocked) {
            $body .= html_writer::div(
                get_string($blocked, 'quizaccess_qawana'),
                'qawana-quizpanel-alert',
                ['role' => 'alert']
            );
        }
        if ($staff) {
            // Not linked, free trial ended or licence inactive.
            $body .= \quizaccess_qawana\local\service_status::render_notices(
                has_capability('moodle/site:config', context_system::instance())
            );
        }
        if ($staff || $preview) {
            // Students already see "taken in the app" in the access message; this is only for teachers.
            $body .= html_writer::div(
                get_string($camera ? 'quizpanel_app' : 'quizpanel_app_monitor', 'quizaccess_qawana'),
                'qawana-quizpanel-text'
            );
        }
        $actions = '';
        if ($staff) {
            // Teachers: link to the Qawana report of incidents and captures.
            $url = new moodle_url('/mod/quiz/accessrule/qawana/report.php', ['cmid' => $this->quizobj->get_cmid()]);
            $actions .= html_writer::link(
                $url,
                \quizaccess_qawana\local\ui::icon('shield') . html_writer::span(get_string('reportbutton', 'quizaccess_qawana')),
                ['class' => 'btn qawana-report-btn']
            );
        }
        if ($preview) {
            // Teachers and administrators: take the exam in Qawana as a preview.
            $actions .= self::launch_button(
                $this->quizobj->get_cmid(),
                get_string('previewbutton', 'quizaccess_qawana'),
                'btn qawana-preview-btn'
            );
        }
        if ($actions !== '') {
            $body .= html_writer::div($actions, 'qawana-quizpanel-actions');
        }
        if ($preview) {
            $body .= html_writer::div(get_string('previewbutton_help', 'quizaccess_qawana'), 'qawana-quizpanel-note');
        }
        if (!$staff && !$blocked && $camera) {
            // Students: they can register their biometrics (face and ID document) early with their phone.
            $back = new moodle_url('/mod/quiz/view.php', ['id' => $this->quizobj->get_cmid()]);
            $body .= html_writer::link(
                new moodle_url('/mod/quiz/accessrule/qawana/identity.php', ['returnurl' => $back->out_as_local_url(false)]),
                get_string('identitylink', 'quizaccess_qawana'),
                ['class' => 'qawana-identity-link']
            );
        }
        return html_writer::div($head . $body, 'qawana-quizpanel' . ($blocked ? ' qawana-quizpanel-off' : ''));
    }
}
