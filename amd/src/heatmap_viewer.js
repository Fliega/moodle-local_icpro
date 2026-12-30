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
 * Shows the numbers behind a bar of the video heatmap, with the pointer or the arrow keys.
 *
 * @module     local_icpro/heatmap_viewer
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {getString} from 'core/str';
import Notification from 'core/notification';

/**
 * Make one heatmap work.
 *
 * @param {Element} figure
 */
const attach = (figure) => {
    const box = figure.querySelector('.icpro-bars');
    const slots = [...box.querySelectorAll('.icpro-barslot')];
    const readout = figure.querySelector('[data-region="icpro-readout"]');
    let current = -1;

    const show = async(index) => {
        if (index === current || !slots[index]) {
            return;
        }
        if (slots[current]) {
            slots[current].classList.remove('icpro-chosen');
        }
        current = index;
        slots[index].classList.add('icpro-chosen');
        const {time, views, again, left} = slots[index].dataset;
        const text = await getString('heatmap_readout', 'local_icpro', {time, views, again, left});
        if (index === current) {
            readout.textContent = text;
        }
    };

    box.addEventListener('pointermove', (event) => {
        const slot = event.target.closest('.icpro-barslot');
        if (slot) {
            show(slots.indexOf(slot)).catch(Notification.exception);
        }
    });
    box.addEventListener('keydown', (event) => {
        const goal = {ArrowRight: current + 1, ArrowLeft: current - 1, Home: 0, End: slots.length - 1}[event.key];
        if (goal !== undefined) {
            event.preventDefault();
            show(Math.min(slots.length - 1, Math.max(0, goal))).catch(Notification.exception);
        }
    });
};

/**
 * Start.
 */
export const init = () => {
    document.querySelectorAll('[data-region="icpro-heatmap"]').forEach(attach);
};
