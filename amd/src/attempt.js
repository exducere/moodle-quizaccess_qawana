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
 * Attempt detail: annul and revert forms (<dialog> windows), collapsible blocks and timeline.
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
    // Timeline: fold or unfold every question, and show only those with incidents.
    document.querySelectorAll('[data-qawana-timeline]').forEach((timeline) => {
        const questions = [...timeline.querySelectorAll('.qawana-timeline-question')];
        const folds = questions.map((question) => question.querySelector('details'));
        const foldall = timeline.querySelector('[data-qawana-foldall]');
        const anyOpen = () => folds.some((fold) => fold.open && !fold.parentNode.hidden);
        const sync = () => {
            const open = anyOpen();
            foldall?.querySelectorAll('[data-qawana-when]').forEach((label) => {
                label.hidden = (label.dataset.qawanaWhen === 'open') !== open;
            });
        };
        folds.forEach((fold) => fold.addEventListener('toggle', sync));
        foldall?.addEventListener('click', () => {
            const open = !anyOpen();
            folds.forEach((fold) => {
                fold.open = open;
            });
            sync();
        });
        const filters = timeline.querySelectorAll('[data-qawana-filter]');
        filters.forEach((button) => button.addEventListener('click', () => {
            const only = button.dataset.qawanaFilter === 'incidents';
            filters.forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            questions.forEach((question) => {
                question.hidden = only && !question.classList.contains('has-incidents');
            });
            sync();
        }));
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
    const dialogs = [...document.querySelectorAll('dialog.qawana-dialog')]
        .filter((dialog) => typeof dialog.showModal === 'function');
    dialogs.forEach((dialog) => {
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
    const open = (dialog) => {
        dialog.showModal();
        dialog.querySelector('textarea')?.focus();
    };
    document.querySelectorAll('[data-qawana-open]').forEach((button) => {
        const dialog = dialogs.find((one) => one.id === button.dataset.qawanaOpen);
        if (dialog) {
            button.addEventListener('click', () => open(dialog));
        }
    });
    // One dialog for every incident: it is filled in with the one whose button was pressed.
    const ignore = dialogs.find((one) => one.id === 'qawana-ignore-dialog');
    document.querySelectorAll('[data-qawana-ignore]').forEach((button) => {
        button.addEventListener('click', () => {
            const area = ignore.querySelector('textarea');
            if (ignore.querySelector('[name="anchor"]').value !== button.dataset.anchor) {
                area.value = '';
                area.dispatchEvent(new Event('input'));
            }
            ['session', 'type', 'occurredat', 'ordinal', 'anchor'].forEach((name) => {
                ignore.querySelector(`[name="${name}"]`).value = button.dataset[name];
            });
            ignore.querySelector('[data-qawana-ignorelabel]').textContent = button.dataset.label;
            open(ignore);
        });
    });
};
