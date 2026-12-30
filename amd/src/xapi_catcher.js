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
 * Opens H5P in the texts of an activity with the player of the plugin, which sends the results to the gradebook.
 *
 * Files of the activity itself are sent there by the server. Links into the content bank say nothing about the activity they
 * stand in, therefore this script adds it.
 *
 * @module     local_icpro/xapi_catcher
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Activity an element belongs to.
 *
 * @param {Element} element
 * @param {number[]} cmids
 * @param {boolean} single Whether the page shows one activity only.
 * @returns {number}
 */
const activityOf = (element, cmids, single) => {
    if (single) {
        return cmids[0];
    }
    const holder = element.closest('[data-for="cmitem"][data-id], li.activity[data-id], li[id^="module-"]');
    const id = holder ? Number(holder.dataset.id || holder.id.replace('module-', '')) : 0;
    return cmids.includes(id) ? id : 0;
};

/**
 * Change the frames of a page.
 *
 * @param {number[]} cmids Activities with a grade for embedded H5P.
 * @param {boolean} single
 */
export const init = (cmids, single) => {
    const change = (iframe) => {
        const source = iframe.getAttribute('src') || '';
        const cmid = source.includes('/h5p/embed.php?') ? activityOf(iframe, cmids, single) : 0;
        const url = cmid ? new URL(source, window.location.href).searchParams.get('url') : '';
        if (url) {
            iframe.src = `${M.cfg.wwwroot}/local/icpro/player.php?id=${cmid}&url=${encodeURIComponent(url)}`;
        }
    };
    const root = document.querySelector('#region-main') || document.body;
    root.querySelectorAll('iframe').forEach(change);
    // The course page loads sections and changed activities later.
    new MutationObserver((changes) => changes.forEach((entry) => entry.addedNodes.forEach((node) => {
        if (node.querySelectorAll) {
            node.querySelectorAll('iframe').forEach(change);
        }
    }))).observe(root, {childList: true, subtree: true});
};
