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
 * Annul and revert forms in the attempt detail (<dialog> windows).
 *
 * @module     quizaccess_qawana/attempt
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Opens each dialog from its button and requires details that are not only spaces.
 */
export const init = () => {
    // Collapsible blocks: a single button label, "Show" when collapsed and "Hide" when expanded.
    document.querySelectorAll('details.qawana-fold').forEach((fold) => {
        const sync = () => {
            fold.querySelector('.qawana-toggle-show')?.classList.toggle('d-none', fold.open);
            fold.querySelector('.qawana-toggle-hide')?.classList.toggle('d-none', !fold.open);
        };
        fold.addEventListener('toggle', sync);
        sync();
    });
    // A missing photo (for example, a side of the room that was not taken) leaves no gap.
    document.querySelectorAll('.qawana-timeline-photo img').forEach((img) => {
        const hide = () => {
            img.parentNode.hidden = true;
        };
        if (img.complete && img.naturalWidth === 0) {
            hide();
        }
        img.addEventListener('error', hide);
    });
    document.querySelectorAll('[data-qawana-open]').forEach((button) => {
        const dialog = document.getElementById(button.dataset.qawanaOpen);
        if (!dialog || typeof dialog.showModal !== 'function') {
            return;
        }
        button.addEventListener('click', () => {
            dialog.showModal();
            dialog.querySelector('textarea')?.focus();
        });
        dialog.querySelectorAll('textarea[required]').forEach((area) => {
            area.addEventListener('input', () => {
                area.setCustomValidity(area.value.trim().length >= 5 ? '' : area.getAttribute('placeholder') || ' ');
            });
            area.dispatchEvent(new Event('input'));
        });
        dialog.addEventListener('click', (e) => {
            if (e.target === dialog) {
                dialog.close();
            }
        });
    });
};
