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
 * Library functions for quizaccess_qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs when the registration code is saved: links this Moodle site with the Qawana service.
 *
 * Stores site_id, the site secret and the public signing key, clears the code
 * (it can be used once) and downloads the first licence.
 */
function quizaccess_qawana_register_site(): void {
    $code = trim((string) get_config('quizaccess_qawana', 'registrationcode'));
    if ($code === '') {
        return;
    }
    try {
        $client = new \quizaccess_qawana\local\api_client();
        $client->register_site($code);
        \quizaccess_qawana\local\license::refresh();
        unset_config('lastregistrationerror', 'quizaccess_qawana');
        \core\notification::success(get_string('registrationok', 'quizaccess_qawana'));
    } catch (\moodle_exception $e) {
        // Shown on the settings page (before 0.9.2 it only went to debugging()).
        set_config('lastregistrationerror', $e->getMessage(), 'quizaccess_qawana');
        \core\notification::error(get_string('registrationfailed', 'quizaccess_qawana', $e->getMessage()));
        debugging('Qawana: could not register the site: ' . $e->getMessage(), DEBUG_DEVELOPER);
    } finally {
        set_config('registrationcode', '', 'quizaccess_qawana');
    }
}

/**
 * Moodle 4.1 to 4.3: same as the before_http_headers hook of db/hooks.php (Moodle 4.4+ calls
 * the hook instead and skips this function).
 */
function quizaccess_qawana_before_http_headers(): void {
    \quizaccess_qawana\hook_callbacks::admin_notices();
}
