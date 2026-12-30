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
 * Height of a page inside of the frame of an activity. A page that never tells its height stays invisible.
 *
 * @module     local_icpro/frame
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const REPEATS = 20;
const PAUSE = 500;

/**
 * Tell the page around about the height.
 *
 * @param {HTMLElement} root
 */
export const announce = (root) => {
    if (window.parent === window || document.fullscreenElement) {
        return;
    }
    const scrollHeight = Math.ceil(root.getBoundingClientRect().height);
    window.parent.postMessage({context: 'h5p', action: 'resize', scrollHeight}, '*');
};

/**
 * Keep the page around informed.
 *
 * @param {HTMLElement} root
 */
export const follow = (root) => {
    new ResizeObserver(() => announce(root)).observe(root);
    window.parent.postMessage({context: 'h5p', action: 'hello'}, '*');
};

/**
 * Show a page that holds a message only. Its height never changes, and the page around may start to listen later.
 */
export const showMessage = () => {
    const root = document.querySelector('.icpro-player');
    follow(root);
    let left = REPEATS;
    const timer = setInterval(() => {
        announce(root);
        left--;
        if (!left) {
            clearInterval(timer);
        }
    }, PAUSE);
};
