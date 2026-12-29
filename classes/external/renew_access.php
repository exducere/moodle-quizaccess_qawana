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
use quizaccess_qawana\local\launcher;

defined('MOODLE_INTERNAL') || die();

// Moodle 4.1: declares the 4.2+ class names used below.
\quizaccess_qawana\local\compat::aliases();

/**
 * More time for the access of the app while the attempt is open (see launcher::renew()).
 * Only works with the token that enter.php gave the app, and only for that token.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renew_access extends external_api {
    /**
     * No parameters: everything comes from the token's launch.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Renews the access.
     *
     * @return array
     */
    public static function execute(): array {
        global $USER;
        self::validate_parameters(self::execute_parameters(), []);
        $token = optional_param('wstoken', '', PARAM_ALPHANUM);
        $now = time();
        $launch = launcher::launch_for_token($token, (int) $USER->id, $now);
        if (!$launch) {
            throw new \moodle_exception('invalidentry', 'quizaccess_qawana');
        }
        // The student must still be able to enter the course and see the quiz.
        $context = \context_module::instance($launch->cmid);
        self::validate_context($context);
        if (!launcher::can_launch($context, (int) $USER->id)) {
            throw new \required_capability_exception($context, 'mod/quiz:attempt', 'nopermissions', '');
        }
        $launch = launcher::renew($token, (int) $USER->id, $now);
        return ['validuntil' => (int) $launch->timeexpires, 'secondsleft' => (int) $launch->timeexpires - $now];
    }

    /**
     * Describes the returned data.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'validuntil' => new external_value(PARAM_INT, 'When the access of the app ends'),
            'secondsleft' => new external_value(PARAM_INT, 'Seconds until then, whatever the clock of the computer says'),
        ]);
    }
}
