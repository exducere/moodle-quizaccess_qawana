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
 * Status of the code shown by launch.php: when the app has used it or the attempt has finished, the
 * page goes back to the quiz start. Only for the owner of the launch.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_launch_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'launchid' => new external_value(PARAM_INT, 'Launch created by launch.php'),
        ]);
    }

    /**
     * Returns the status; everything false if the launch belongs to another user.
     *
     * @param int $launchid
     * @return array
     */
    public static function execute(int $launchid): array {
        global $DB, $USER;
        ['launchid' => $launchid] = self::validate_parameters(self::execute_parameters(), ['launchid' => $launchid]);
        $cmid = $DB->get_field(launcher::TABLE_LAUNCH, 'cmid', ['id' => $launchid, 'userid' => $USER->id]);
        self::validate_context($cmid ? \context_module::instance($cmid) : \context_system::instance());
        return launcher::launch_state($launchid, (int) $USER->id);
    }

    /**
     * Describes the returned data.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'used' => new external_value(PARAM_BOOL, 'The app has entered Moodle with this launch'),
            'finished' => new external_value(PARAM_BOOL, 'The student finished an attempt after creating it'),
        ]);
    }
}
