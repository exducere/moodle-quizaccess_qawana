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
 * Shows how far the biometric registration on the phone is, and reloads the page when it is done.
 *
 * @module     quizaccess_qawana/identity
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {get_strings as getStrings} from 'core/str';

/** Time between checks (ms). */
const INTERVAL = 3000;

/** Time until the next check after an error (ms). */
const RETRY = 5000;

/** Steps reported by the phone. */
const STEPS = ['consent', 'face', 'document', 'uploading'];

/**
 * Checks the registration every few seconds.
 *
 * @param {String} checkinid
 * @param {String} reloadurl Page to load when it is completed or expired.
 */
export const init = async(checkinid, reloadurl) => {
    const label = document.querySelector('[data-qawana-identity-status]');
    if (!label) {
        return;
    }
    const component = 'quizaccess_qawana';
    const [expired, ...steps] = await getStrings([
        {key: 'identityexpired', component},
        ...STEPS.map((step) => ({key: 'identitystep_' + step, component})),
    ]);
    const check = async() => {
        let wait = INTERVAL;
        try {
            const status = await Ajax.call([{
                methodname: 'quizaccess_qawana_get_identity_status',
                args: {checkinid},
            }])[0];
            if (status.state === 'completed') {
                window.location.href = reloadurl;
                return;
            }
            if (status.state === 'expired') {
                const link = document.createElement('a');
                link.href = reloadurl;
                link.textContent = expired;
                label.replaceChildren(link);
                return;
            }
            const step = STEPS.indexOf(status.step);
            if (status.state === 'connected' && step >= 0) {
                label.textContent = steps[step];
            }
        } catch (error) {
            // No network: retried later.
            wait = RETRY;
        }
        setTimeout(check, wait);
    };
    setTimeout(check, INTERVAL);
};
