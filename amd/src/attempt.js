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
 * Formularios de anular y reversar en el detalle del intento (ventanas <dialog>).
 *
 * @module     quizaccess_qawana/attempt
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Abre cada ventana con su botón y exige un detalle que no sea sólo espacios.
 */
export const init = () => {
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
