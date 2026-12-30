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
 * Plays the steps of an attempt one after the other.
 *
 * @module     local_icpro/replay
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {getString} from 'core/str';
import Notification from 'core/notification';

const SPEED = 8;
const LONGEST = 2000;
const SHORTEST = 250;

/**
 * Start.
 */
export const init = () => {
    const root = document.querySelector('[data-region="icpro-replay"]');
    const range = root && root.querySelector('[data-region="icpro-range"]');
    if (!range) {
        return;
    }
    const steps = [...root.querySelectorAll('.icpro-event')];
    const button = root.querySelector('[data-action="icpro-play"]');
    const clock = root.querySelector('[data-region="icpro-clock"]');
    let timer = null;

    const show = (index, move) => {
        steps.forEach((step, number) => {
            step.classList.toggle('icpro-later', number > index);
            step.classList.toggle('icpro-now', number === index);
        });
        range.value = index;
        clock.textContent = steps[index].dataset.clock;
        range.setAttribute('aria-valuetext', steps[index].innerText.replace(/\s+/g, ' ').trim());
        if (move) {
            steps[index].scrollIntoView({block: 'nearest'});
        }
    };

    const label = async(playing) => {
        button.setAttribute('aria-pressed', playing ? 'true' : 'false');
        button.textContent = await getString(playing ? 'replay_pause' : 'replay_play', 'local_icpro');
    };

    const stop = () => {
        clearTimeout(timer);
        timer = null;
        label(false).catch(Notification.exception);
    };

    const next = () => {
        const index = Number(range.value);
        if (index >= steps.length - 1) {
            stop();
            return;
        }
        // Long breaks are shortened, so that nobody waits for a learner who is thinking.
        const wait = 1000 * (steps[index + 1].dataset.at - steps[index].dataset.at) / SPEED;
        timer = setTimeout(() => {
            show(index + 1, true);
            next();
        }, Math.min(LONGEST, Math.max(SHORTEST, wait)));
    };

    button.addEventListener('click', () => {
        if (timer) {
            stop();
            return;
        }
        if (Number(range.value) >= steps.length - 1) {
            show(0, true);
        }
        label(true).catch(Notification.exception);
        next();
    });
    range.addEventListener('input', () => {
        if (timer) {
            stop();
        }
        show(Number(range.value), true);
    });
    show(steps.length - 1, false);
};
