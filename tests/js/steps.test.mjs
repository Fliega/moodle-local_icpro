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
 * Recorded steps: videos, clicks, and what is sent when somebody leaves.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, page, seen, send, server, settle} from './kit/moodle.mjs';

const open = async(t, config = {}) => {
    t.mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1800000000000});
    page('<textarea aria-label="Answer"></textarea><button>Check</button><p>Text</p>');
    window.console = {...console, error: () => undefined, warn: () => undefined};
    window.crypto = {getRandomValues: (list) => crypto.getRandomValues(list)};
    server.answers({'local_icpro_record_events': {stored: 1}});
    const telemetry = await load('telemetry');
    telemetry.init({cmid: 7, token: 'tok', userid: 3, telemetry: true, single: false, ...config});
    return {telemetry, events: () => server.requests.flatMap(({args}) => JSON.parse(args.events))};
};

/** A video that a test can play. */
const video = () => {
    const listeners = {};
    return {now: 0, getCurrentTime() {
        return this.now;
    }, getDuration: () => 100, on: (name, listener) => {
        listeners[name] = listener;
    }, state: (data) => listeners.stateChange({data})};
};

test('Watched seconds count once, and a jump is no watching', async(t) => {
    const {telemetry, events} = await open(t);
    const film = video();
    const around = {name: 'H5P.InteractiveVideo', id: 'film', instance: {video: film}};
    telemetry.attach(Object.assign(window, {H5P: {icpro: [around, {name: 'H5P.Video', id: '', instance: film}]}}));
    film.state(1);
    const play = (seconds) => {
        for (let i = 0; i < seconds * 2; i++) {
            t.mock.timers.tick(500);
            film.now += 0.5;
        }
    };
    play(10);
    film.now = 0;
    play(10);
    film.now = 80;
    t.mock.timers.tick(500);
    film.state(2);
    await settle(40);
    const all = events();
    const watched = all.filter((one) => one.type === 'watched').at(-1);
    assert.equal(watched.subcontent, 'film');
    assert.ok(watched.time >= 10 && watched.time <= 12, String(watched.time));
    assert.deepEqual(all.filter((one) => one.type === 'seeked').map((one) => one.time), [0, 80]);
    assert.deepEqual(all.filter((one) => ['played', 'paused'].includes(one.type)).map((one) => one.type), ['played', 'paused']);
});

test('Clicks and typed answers are noted, with a limit, and only when recording is on', async(t) => {
    const {telemetry, events} = await open(t);
    telemetry.attach(Object.assign(window, {H5P: {}}));
    document.querySelector('button').click();
    document.querySelector('p').click();
    const field = document.querySelector('textarea');
    field.value = '<b>p<0.05</b>' + 'x'.repeat(5000);
    send(field, 'change');
    await telemetry.flush();
    const [, click, typed] = events();
    assert.deepEqual([click.type, click.response], ['clicked', 'Check']);
    assert.ok(typed.response.startsWith('Answer: <b>p<0.05</b>x'));
    assert.ok(typed.response.length < 1100);
    t.mock.timers.reset();

    const quiet = await open(t, {telemetry: false});
    quiet.telemetry.attach(Object.assign(window, {H5P: {}}));
    document.querySelector('button').click();
    await quiet.telemetry.flush();
    assert.equal(quiet.events().length, 0);
});

test('An answered question is reported at once, also without recording, but not in an exam', async(t) => {
    const statement = {verb: {id: 'x/answered'}, object: {id: 'x?subContentId=q-1'}, result: {response: '2', score: {raw: 1, max: 1}}};
    for (const [single, count] of [[false, 1], [true, 0]]) {
        const {telemetry, events} = await open(t, {telemetry: false, single});
        telemetry.addStatement(statement);
        await settle(40);
        assert.equal(events().length, count);
        if (count) {
            assert.deepEqual([events()[0].subcontent, events()[0].response], ['q-1', '2']);
        }
        t.mock.timers.reset();
    }
});

test('When the page closes, the rest goes with a beacon, or waits without a network', async(t) => {
    const {telemetry, events} = await open(t);
    telemetry.add('copy');
    window.dispatchEvent(new window.Event('pagehide'));
    assert.equal(seen.beacons.length, 1);
    const [call] = JSON.parse(await seen.beacons[0].body.text());
    assert.deepEqual(JSON.parse(call.args.events).map((one) => one.type), ['opened', 'copy']);
    navigator.onLine = false;
    server.state = 'refused';
    telemetry.add('paste');
    window.dispatchEvent(new window.Event('pagehide'));
    await settle(40);
    assert.equal(seen.beacons.length, 1);
    const queue = await load('queue');
    assert.equal((await queue.waiting(3)).length, 1);
    assert.equal(events().length, 1);
});
