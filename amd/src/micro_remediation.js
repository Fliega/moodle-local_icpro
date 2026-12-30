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
 * Shows remedial material on top of an H5P after a wrong answer.
 *
 * @module     local_icpro/micro_remediation
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const SECONDS = 5;

let queue = [];
let current = null;
let report = null;

/**
 * Element with the material.
 *
 * @returns {HTMLElement[]}
 */
const cards = () => Array.from(document.querySelectorAll('[data-region="icpro-remedy"]'));

/**
 * Show the next card of the queue.
 */
const next = () => {
    if (current || !queue.length) {
        return;
    }
    current = queue.shift();
    const {card, back} = current;
    const button = card.querySelector('[data-action="icpro-continue"]');
    const holder = card.querySelector('template');
    if (holder) {
        // A linked H5P is loaded only when somebody needs it.
        holder.replaceWith(holder.content.cloneNode(true));
    }
    card.hidden = false;
    card.focus();
    button.disabled = true;
    let left = SECONDS;
    const counter = button.querySelector('[data-region="icpro-countdown"]');
    counter.textContent = left;
    const clock = setInterval(() => {
        left--;
        counter.textContent = left > 0 ? left : '';
        if (left <= 0) {
            clearInterval(clock);
            button.disabled = false;
        }
    }, 1000);
    button.onclick = () => {
        card.hidden = true;
        report('remedied', {subcontent: card.dataset.subcontent || undefined});
        current = null;
        if (back && back.focus) {
            back.focus();
        }
        next();
    };
};

/**
 * Look at an answer.
 *
 * @param {string} subcontent Id of the question, empty for the whole H5P.
 * @param {number} scaled Result from 0 to 1.
 */
export const check = (subcontent, scaled) => {
    cards().forEach((card) => {
        if (card.dataset.subcontent !== subcontent || scaled >= Number(card.dataset.minscaled)) {
            return;
        }
        const waits = queue.some((entry) => entry.card === card) || (current && current.card === card);
        if (!waits) {
            queue.push({card, back: document.activeElement});
        }
    });
    next();
};

/**
 * Prepare the cards.
 *
 * @param {Function} reporter Gets the name of an event and its details.
 */
export const init = (reporter) => {
    report = reporter;
    queue = [];
    cards().forEach((card) => card.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') {
            return;
        }
        // Keep the focus inside of the card.
        const stops = Array.from(card.querySelectorAll('a[href], button:not([disabled]), iframe, input'));
        const last = stops[stops.length - 1];
        if (!stops.length || (event.shiftKey && document.activeElement === stops[0])) {
            event.preventDefault();
            (last || card).focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            stops[0].focus();
        }
    }));
};
