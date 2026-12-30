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
 * Box that ticks all others of its group.
 *
 * @module     local_icpro/check_all
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Start.
 */
export const init = () => {
    document.querySelectorAll('[data-region="icpro-checks"]').forEach((group) => {
        const all = group.querySelector('[data-action="icpro-all"]');
        const boxes = [...group.querySelectorAll('input[type="checkbox"]')].filter((box) => box !== all);
        all.addEventListener('change', () => boxes.forEach((box) => {
            box.checked = all.checked;
        }));
        boxes.forEach((box) => box.addEventListener('change', () => {
            all.checked = boxes.every((other) => other.checked);
        }));
    });
};
