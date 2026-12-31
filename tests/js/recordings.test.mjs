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
 * Recordings of learners: they exist only in the page until the server has them.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {server, settle, text, texts} from './kit/moodle.mjs';
import {open} from './player.mjs';

/** A player with one recorder. */
const recorder = async(t) => {
    let deliver = null;
    const part = {name: 'H5P.AudioRecorder', id: 'speech', instance: {recorder: {on: (name, listener) => {
        deliver = listener;
    }}}};
    const player = await open(t, {parts: [part]});
    server.answers({'upload.php': {stored: true}});
    const sent = () => server.named('upload.php').map(({args}) => args.get('recording'));
    return {...player, sent, record: async(data) => {
        deliver({data});
        await settle();
    }};
};

test('A recording is sent at once, with the place it belongs to', async(t) => {
    const player = await recorder(t);
    await player.record('sound');
    assert.deepEqual(player.sent(), ['sound']);
    const form = server.named('upload.php')[0].args;
    assert.deepEqual(['id', 'token', 'item', 'subcontent', 'sesskey'].map((name) => form.get(name)), [7, 'tok', 0, 'speech', 'key']);
    assert.equal(player.message(), texts.recordingsaved);
});

for (const state of ['refused', 'down', 'garbage', 'hanging']) {
    test(`Without the server (${state}) a recording is sent again, and the page speaks no technical language`, async(t) => {
        const player = await recorder(t);
        server.state = state;
        await player.record('sound');
        await player.wait(61);
        assert.equal(player.message(), texts.recordingwaits);
        server.state = 'ok';
        server.requests = [];
        await player.wait(65);
        assert.deepEqual(player.sent(), ['sound']);
        assert.equal(player.message(), texts.recordingsaved);
    });
}

test('Handing in tries a waiting recording once more and warns when it would be missing', async(t) => {
    const player = await recorder(t);
    server.state = 'hanging';
    await player.record('sound');
    player.action('submit').click();
    await player.wait(6);
    assert.equal(player.region('confirm').hidden, false);
    assert.match(player.region('confirm-text').textContent, new RegExp(texts.handin_recording));
    player.action('cancel').click();
    server.state = 'ok';
    await player.wait(75);
    player.action('submit').click();
    await player.wait(1);
    assert.doesNotMatch(player.region('confirm-text').textContent, new RegExp(texts.handin_recording));
});

test('The network comes back: the recording goes at once', async(t) => {
    const player = await recorder(t);
    server.state = 'refused';
    await player.record('sound');
    server.state = 'ok';
    server.requests = [];
    window.dispatchEvent(new window.Event('online'));
    await settle(40);
    assert.deepEqual(player.sent(), ['sound']);
});

test('Recorded again while the first one is on its way: the last one arrives last', async(t) => {
    const player = await recorder(t);
    let release = null;
    server.answers({'upload.php': (form) => (form.get('recording') === 'first' ? new Promise((resolve) => {
        release = () => resolve({stored: true});
    }) : {stored: true})});
    await player.record('first');
    await player.record('second');
    assert.deepEqual(player.sent(), ['first']);
    release();
    await settle();
    assert.deepEqual(player.sent(), ['first', 'second']);
    assert.equal(player.message(), texts.recordingsaved);
});

test('A refused recording is not sent again, an ended login is named', async(t) => {
    const player = await recorder(t);
    server.answers({'upload.php': {error: 'This is <b>too</b> large.', errorcode: 'error_toolarge'}});
    await player.record('sound');
    assert.equal(player.message(), text('recordingfailed', undefined, 'This is <b>too</b> large.'));
    await player.wait(30);
    assert.equal(player.sent().length, 1);
    server.answers({'upload.php': {error: 'You are not logged in', errorcode: 'requireloginerror'}});
    await player.record('sound');
    assert.equal(player.message(), texts.recordinglogin);
});
