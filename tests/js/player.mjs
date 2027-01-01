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
 * The page of the player, with a stand-in for the H5P inside of it.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {load, page, server, settle, template} from './kit/moodle.mjs';

/** Answer of the server after handing in. */
export const RESULT = {status: 'stored', raw: 1, max: 2, scaled: 0.5, left: -1, waiting: 0};

/** One question whose answer is a text. */
const question = (contentId, answer = '') => ({
    contentId,
    answer,
    getCurrentState() {
        return {answer: this.answer};
    },
    getXAPIData() {
        return {statement: {verb: {id: 'http://adlnet.gov/expapi/verbs/answered'}, object: {id: `x?subContentId=q${contentId}`},
            result: {response: this.answer, score: {raw: 0, max: 1}}}};
    },
});

/**
 * Opens the player.
 *
 * @param {Object} t Test, for the clock.
 * @param {Object} [options] With config, context (of the template), before (runs with the queue before the start), and slow
 *     (numbers of items that start only with ready()).
 * @returns {Promise<Object>}
 */
export const open = async(t, {config = {}, context = {}, before = null, slow = [], parts = [], run = true} = {}) => {
    t.mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1800000000000});
    const settings = {mode: 'activity', cmid: 7, userid: 3, token: 'tok', page: 'now', before: '', stateage: null, items: [11], state: {},
        single: true, offline: true, telemetry: false, lockdown: 0, remediate: false, worked: 60, ...config};
    const items = settings.items.map((cid, index) => ({html: `<div class="h5p-content" data-content-id="${cid}"></div>`, title: `Item ${cid}`,
        index, number: index + 1, first: !index}));
    page();
    const root = document.createElement('div');
    root.innerHTML = template('player', {items, several: items.length > 1, bar: true, single: settings.single, overlay: false,
        logged: false, preview: false, limited: settings.limited ?? false, left: 2, remedies: [], title: 'Exam: A & B', json: '{}', ...context});
    document.body.append(root);
    document.querySelector('[data-region="icpro-config"]').textContent = JSON.stringify(settings);
    // Without "subtle" the checksums are empty, as on a page without HTTPS.
    window.crypto = {getRandomValues: (list) => crypto.getRandomValues(list)};
    window.console = {...console, error: (error) => problems.push(error), warn: () => undefined};
    const problems = [];
    const made = {};
    const heard = [];
    const start = (cid) => {
        const saved = window.H5PIntegration.contents[`cid-${cid}`].contentUserData;
        made[cid] = question(cid, saved ? JSON.parse(saved[0].state).answer : '');
        window.H5P.instances.push(made[cid]);
    };
    window.H5PIntegration = {contents: Object.fromEntries(settings.items.map((cid) => [`cid-${cid}`, {}]))};
    window.H5P = {
        instances: [], icpro: parts, trigger: () => undefined,
        externalDispatcher: {on: (name, listener) => heard.push(listener)},
        init: (holder) => {
            const cid = Number(holder.querySelector('.h5p-content').dataset.contentId);
            if (!slow.includes(cid)) {
                start(cid);
            }
        },
    };
    server.answers({'local_icpro_save_state': {saved: true}, 'local_icpro_submit_attempt': RESULT, 'local_icpro_record_events': {stored: 1}});
    const queue = await load('queue');
    if (before) {
        await before(queue);
    }
    const player = await load('player');
    const started = run ? player.init() : null;
    await settle(40);
    const region = (name) => document.querySelector(`[data-region="icpro-${name}"]`);
    const action = (name) => document.querySelector(`[data-action="icpro-${name}"]`);
    return {
        queue, player, started, made, problems, region, action,
        ready: start,
        message: () => (region('message').hidden ? '' : region('message').textContent),
        status: () => region('status').dataset.status,
        /** An xAPI event of a content. */
        says: (cid, statement) => heard.forEach((listener) => listener.call(made[cid], {data: {statement}})),
        /** Lets time go by, with everything that happens in it. */
        async wait(seconds, step = 500) {
            for (let i = 0; i < seconds * 1000 / step; i++) {
                t.mock.timers.tick(step);
                await settle(3);
            }
            await settle();
        },
        async handIn() {
            action('submit').click();
            await settle();
            action('confirm').click();
            await settle();
        },
        /** Answers of the requests for handing in, by item. */
        handed: () => server.named('submit_attempt').map(({args}) => Object.fromEntries(Object.entries(JSON.parse(args.statements))
            .map(([index, list]) => [index, list.map((one) => one.result.response).join()]))),
    };
};
