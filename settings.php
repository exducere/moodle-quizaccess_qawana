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
 * Ajustes de administración: conexión con el SaaS de Qawana y página del estudiante.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings->add(new admin_setting_heading('quizaccess_qawana/connection',
        get_string('connection', 'quizaccess_qawana'), get_string('connection_desc', 'quizaccess_qawana')));

    $settings->add(new admin_setting_configtext('quizaccess_qawana/apiurl',
        get_string('apiurl', 'quizaccess_qawana'), get_string('apiurl_desc', 'quizaccess_qawana'), '', PARAM_URL));

    $code = new admin_setting_configpasswordunmask('quizaccess_qawana/registrationcode',
        get_string('registrationcode', 'quizaccess_qawana'), get_string('registrationcode_desc', 'quizaccess_qawana'), '');
    $code->set_updatedcallback('quizaccess_qawana_register_site');
    $settings->add($code);

    $siteid = get_config('quizaccess_qawana', 'siteid');
    $status = $siteid
        ? get_string('registeredas', 'quizaccess_qawana', s($siteid))
        : get_string('notregistered', 'quizaccess_qawana');
    $settings->add(new admin_setting_description('quizaccess_qawana/status',
        get_string('registrationstatus', 'quizaccess_qawana'), $status));

    $settings->add(new admin_setting_heading('quizaccess_qawana/appearance',
        get_string('appearance', 'quizaccess_qawana'), get_string('appearance_desc', 'quizaccess_qawana')));
    $settings->add(new admin_setting_configtext('quizaccess_qawana/downloadurl',
        get_string('downloadurl', 'quizaccess_qawana'), get_string('downloadurl_desc', 'quizaccess_qawana'),
        'https://download.qawana.app/', PARAM_URL));
}
