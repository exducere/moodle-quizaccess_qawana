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

namespace quizaccess_qawana;

/**
 * Hook callbacks.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Site administration home (admin/index.php): tells administrators when Qawana is not linked,
     * the free trial ended or there is a plugin update, among Moodle's own notifications. Nowhere
     * else, so it does not get in the way.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        self::admin_notices();
    }

    /**
     * Adds the Qawana notices on the site administration home. Shared by the hook (Moodle 4.4+)
     * and the legacy lib.php callback (Moodle 4.1 to 4.3).
     */
    public static function admin_notices(): void {
        global $PAGE, $CFG;
        if (during_initial_install() || !empty($CFG->upgraderunning) || $PAGE->pagetype !== 'admin-index') {
            return;
        }
        if (!isloggedin() || !has_capability('moodle/site:config', \context_system::instance())) {
            return;
        }
        $types = [
            'error' => \core\output\notification::NOTIFY_ERROR,
            'warning' => \core\output\notification::NOTIFY_WARNING,
            'info' => \core\output\notification::NOTIFY_INFO,
        ];
        foreach (local\service_status::notices(true) as $n) {
            \core\notification::add('<strong>Qawana:</strong> ' . $n['html'], $types[$n['type']]);
        }
    }
}
