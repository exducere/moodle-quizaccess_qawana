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
 * Admin settings: connection to the Qawana service and the student page.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// The registration code callback lives in lib.php. Moodle does not load a quiz access rule's
// lib.php on the settings page, and a callback that is not callable is skipped without any error:
// without this line the code was saved but never used (0.9.4).
require_once(__DIR__ . '/lib.php');

if ($hassiteconfig) {
    $settings->add(new admin_setting_heading(
        'quizaccess_qawana/connection',
        get_string('connection', 'quizaccess_qawana'),
        get_string('connection_desc', 'quizaccess_qawana')
    ));

    $settings->add(new admin_setting_configtext(
        'quizaccess_qawana/apiurl',
        get_string('apiurl', 'quizaccess_qawana'),
        get_string('apiurl_desc', 'quizaccess_qawana'),
        \quizaccess_qawana\local\service_status::DEFAULT_API_URL,
        PARAM_URL
    ));

    $code = new admin_setting_configpasswordunmask(
        'quizaccess_qawana/registrationcode',
        get_string('registrationcode', 'quizaccess_qawana'),
        get_string('registrationcode_desc', 'quizaccess_qawana'),
        ''
    );
    $code->set_updatedcallback('quizaccess_qawana_register_site');
    $settings->add($code);

    $status = '';
    if ($ADMIN->fulltree) {
        // Status of the link, with the steps to link it, the last error and the service notices.
        $service = \quizaccess_qawana\local\service_status::class;
        $siteid = (string) get_config('quizaccess_qawana', 'siteid');
        if ($siteid !== '') {
            $status = get_string('registeredas', 'quizaccess_qawana', s($siteid));
            $end = $service::trial_ends_at();
            if ($end !== null && !$service::trial_expired()) {
                $trial = $service::info()->trial;
                $status .= '<br>' . get_string('trialstatus', 'quizaccess_qawana', (object) [
                    'date' => userdate($end, get_string('strftimedate', 'langconfig')),
                    'used' => (int) ($trial->exams_used ?? 0),
                    'max' => (int) ($trial->max_exams_per_site ?? 0),
                ]);
            }
            $status .= $service::render_notices(true);
        } else {
            $status = html_writer::div(get_string('notregistered', 'quizaccess_qawana'), 'font-weight-bold fw-bold') .
                get_string('linksteps', 'quizaccess_qawana', (object) [
                    'signup' => $service::dashboard_url('/registrarse'),
                    'platforms' => $service::dashboard_url('/plataformas'),
                ]);
        }
        $error = (string) get_config('quizaccess_qawana', 'lastregistrationerror');
        if ($error !== '' && $siteid === '') {
            $status .= html_writer::div(get_string('registrationfailed', 'quizaccess_qawana', s($error)), 'alert alert-danger');
        }
    }
    $settings->add(new admin_setting_description(
        'quizaccess_qawana/status',
        get_string('registrationstatus', 'quizaccess_qawana'),
        $status
    ));

    $settings->add(new admin_setting_configcheckbox(
        'quizaccess_qawana/sendidentity',
        get_string('sendidentity', 'quizaccess_qawana'),
        get_string('sendidentity_desc', 'quizaccess_qawana'),
        1
    ));

    $settings->add(new admin_setting_heading(
        'quizaccess_qawana/appearance',
        get_string('appearance', 'quizaccess_qawana'),
        get_string('appearance_desc', 'quizaccess_qawana')
    ));
    $settings->add(new admin_setting_configtext(
        'quizaccess_qawana/downloadurl',
        get_string('downloadurl', 'quizaccess_qawana'),
        get_string('downloadurl_desc', 'quizaccess_qawana'),
        'https://download.qawana.app/',
        PARAM_URL
    ));

    // Proctoring configuration: default profile for new quizzes and, for each
    // control, a value the institution can lock for every quiz.
    $policy = \quizaccess_qawana\local\policy::class;
    $settings->add(new admin_setting_heading(
        'quizaccess_qawana/policyheading',
        get_string('policy_site_heading', 'quizaccess_qawana'),
        get_string('policy_site_heading_desc', 'quizaccess_qawana')
    ));
    $profiles = [];
    foreach ($policy::PROFILES as $p) {
        $profiles[$p] = get_string('policy_profile_' . $p, 'quizaccess_qawana');
    }
    $settings->add(new admin_setting_configselect(
        'quizaccess_qawana/policy_profile',
        get_string('policy_site_profile', 'quizaccess_qawana'),
        get_string('policy_site_profile_desc', 'quizaccess_qawana'),
        $policy::DEFAULT_PROFILE,
        $profiles
    ));
    $standard = $policy::profile_values($policy::DEFAULT_PROFILE);
    foreach (array_keys($policy::controls()) as $key) {
        $default = $standard[$key];
        $settings->add(new admin_setting_configselect(
            'quizaccess_qawana/policy_' . $key,
            get_string('policy_' . $key, 'quizaccess_qawana'),
            get_string('policy_' . $key . '_help', 'quizaccess_qawana'),
            is_bool($default) ? (int) $default : $default,
            $policy::choices($key)
        ));
        $settings->add(new admin_setting_configcheckbox(
            'quizaccess_qawana/policy_' . $key . '_locked',
            get_string('policy_lock', 'quizaccess_qawana', get_string('policy_' . $key, 'quizaccess_qawana')),
            get_string('policy_lock_desc', 'quizaccess_qawana'),
            0
        ));
    }
    foreach ($policy::LISTS as $key => $list) {
        $options = [];
        foreach ($list['options'] as $o) {
            $options[$o] = get_string($list['string'] . $o, 'quizaccess_qawana');
        }
        $settings->add(new admin_setting_configmulticheckbox(
            'quizaccess_qawana/policy_' . $key,
            get_string('policy_' . $key, 'quizaccess_qawana'),
            get_string('policy_' . $key . '_help', 'quizaccess_qawana'),
            array_fill_keys($standard[$key], 1),
            $options
        ));
        $settings->add(new admin_setting_configcheckbox(
            'quizaccess_qawana/policy_' . $key . '_locked',
            get_string('policy_lock', 'quizaccess_qawana', get_string('policy_' . $key, 'quizaccess_qawana')),
            get_string('policy_lock_desc', 'quizaccess_qawana'),
            0
        ));
    }
}
