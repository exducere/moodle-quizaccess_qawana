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
 * Goes back to the quiz start when the app uses the code shown in launch.php or the attempt finishes.
 *
 * @module     quizaccess_qawana/launchstatus
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/** Time between checks (ms). */
const INTERVAL = 5000;

/** Checks before giving up (2 h). */
const MAX_CHECKS = 1440;

/**
 * Checks the launch every few seconds.
 *
 * @param {Number} launchid
 * @param {String} viewurl Quiz page.
 */
export const init = (launchid, viewurl) => {
    let checks = 0;
    const check = async() => {
        try {
            const status = await Ajax.call([{
                methodname: 'quizaccess_qawana_get_launch_status',
                args: {launchid},
            }])[0];
            if (status.used || status.finished) {
                window.location.replace(viewurl);
                return;
            }
        } catch (error) {
            // No network: retried on the next cycle.
        }
        checks++;
        if (checks < MAX_CHECKS) {
            setTimeout(check, INTERVAL);
        }
    };
    setTimeout(check, INTERVAL);
};
