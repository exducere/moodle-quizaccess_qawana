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

namespace quizaccess_qawana\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use quizaccess_qawana\local\api_client;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * Status of the early biometric registration shown by identity.php. Only for the user who started it,
 * in the same session.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_identity_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'checkinid' => new external_value(PARAM_ALPHANUMEXT, 'Registration created by identity.php'),
        ]);
    }

    /**
     * Asks the Qawana service how far the phone is.
     *
     * @param string $checkinid
     * @return array
     */
    public static function execute(string $checkinid): array {
        global $SESSION;
        ['checkinid' => $checkinid] = self::validate_parameters(self::execute_parameters(), ['checkinid' => $checkinid]);
        self::validate_context(\context_system::instance());
        if (isguestuser() || !in_array($checkinid, $SESSION->quizaccess_qawana_checkins ?? [], true)) {
            throw new \moodle_exception('invalidaccess');
        }
        // The answer may take a while: do not block the other pages of the user meanwhile.
        \core\session\manager::write_close();
        return self::status(new api_client(), $checkinid);
    }

    /**
     * Status in the format of this function.
     *
     * @param api_client $client
     * @param string $checkinid
     * @return array
     */
    public static function status(api_client $client, string $checkinid): array {
        $st = $client->get_enrollment_checkin($checkinid);
        return [
            'state' => clean_param($st->state ?? 'expired', PARAM_ALPHA),
            'step' => clean_param($st->step ?? '', PARAM_ALPHA),
        ];
    }

    /**
     * Describes the returned data.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'waiting, connected, completed or expired'),
            'step' => new external_value(PARAM_ALPHA, 'consent, face, document, uploading or empty'),
        ]);
    }
}
