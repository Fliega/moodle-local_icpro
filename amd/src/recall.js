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
 * Daily repetition on the Dashboard.
 *
 * @module     local_icpro/recall
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';

/**
 * Show the first card that is left.
 *
 * @param {HTMLElement} deck
 * @param {boolean} focus
 */
const next = (deck, focus) => {
    const cards = deck.querySelectorAll('[data-region="icpro-card"]');
    deck.querySelector('[data-region="icpro-left"]').textContent = cards.length;
    if (!cards.length) {
        deck.querySelector('[data-region="icpro-done"]').hidden = false;
        return;
    }
    cards[0].hidden = false;
    if (focus) {
        cards[0].querySelector('.icpro-card-question').focus();
    }
};

/**
 * Listen to the buttons.
 */
export const init = () => {
    const deck = document.querySelector('[data-region="icpro-deck"]');
    if (!deck) {
        return;
    }
    next(deck, false);
    deck.addEventListener('click', async(event) => {
        const card = event.target.closest('[data-region="icpro-card"]');
        const rating = event.target.closest('[data-rating]');
        if (event.target.closest('[data-action="icpro-turn"]')) {
            event.target.closest('[data-action="icpro-turn"]').hidden = true;
            const answer = card.querySelector('[data-region="icpro-answer"]');
            answer.hidden = false;
            answer.focus();
        } else if (rating) {
            const pending = new Pending('local_icpro/recall:rate');
            card.querySelectorAll('[data-rating]').forEach((button) => {
                button.disabled = true;
            });
            try {
                await Ajax.call([{
                    methodname: 'local_icpro_rate_card',
                    args: {id: Number(card.dataset.id), rating: rating.dataset.rating},
                }])[0];
                card.remove();
                next(deck, true);
            } catch (error) {
                card.querySelectorAll('[data-rating]').forEach((button) => {
                    button.disabled = false;
                });
                Notification.exception(error);
            }
            pending.resolve();
        }
    });
};
