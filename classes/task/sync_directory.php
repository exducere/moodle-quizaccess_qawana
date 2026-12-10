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

namespace quizaccess_qawana\task;

/**
 * Scheduled task: sends the Qawana dashboard the user and quiz names it is missing.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_directory extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksyncdirectory', 'quizaccess_qawana');
    }

    /**
     * Runs the task (does nothing until the site is linked with Qawana).
     */
    public function execute() {
        if (!get_config('quizaccess_qawana', 'siteid')) {
            return;
        }
        [$users, $quizzes] = \quizaccess_qawana\local\directory::sync();
        mtrace("Qawana: $users users and $quizzes quizzes sent.");
    }
}
