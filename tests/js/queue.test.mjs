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
 * The outbox: order, repeats, and people who share a device.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, page, refusal, server, settle} from './kit/moodle.mjs';

const open = async(t, {hashes = false} = {}) => {
    t.mock.timers.enable({apis: ['setTimeout', 'Date'], now: 1800000000000});
    page();
    window.console = {...console, warn: () => undefined, error: () => undefined};
    window.crypto = {getRandomValues: (list) => crypto.getRandomValues(list), subtle: hashes ? crypto.subtle : undefined};
    const queue = await load('queue');
    const heard = [];
    queue.listen((name, entry, detail) => heard.push([name, entry.args.n, detail?.errorcode ?? detail?.message ?? detail]));
    return {queue, heard, wait: async(seconds) => {
        for (let i = 0; i < seconds; i++) {
            t.mock.timers.tick(1000);
            await settle(4);
        }
    }};
};

test('Requests go out in the order they came in, and each one once', async(t) => {
    const {queue, heard, wait} = await open(t);
    server.answers({'some_service': ({n}) => n});
    server.state = 'refused';
    queue.send(3, 'some_service', {n: 1});
    await settle();
    t.mock.timers.tick(10);
    queue.send(3, 'some_service', {n: 2});
    await settle();
    assert.equal((await queue.waiting(3)).length, 2);
    server.state = 'ok';
    server.requests = [];
    await wait(40);
    assert.deepEqual(server.requests.map(({args}) => args.n), [1, 2]);
    assert.deepEqual(heard.filter(([name]) => name === 'sent').map(([, n]) => n), [1, 2]);
    assert.equal((await queue.waiting(3)).length, 0);
});

test('Answers of another person on the same device stay where they are', async(t) => {
    const {queue} = await open(t);
    server.answers({'some_service': 1});
    server.state = 'refused';
    queue.send(4, 'some_service', {n: 1});
    await settle();
    server.state = 'ok';
    server.requests = [];
    await queue.flush(3);
    assert.equal(server.requests.length, 0);
    assert.equal((await queue.waiting(4)).length, 1);
    assert.equal((await queue.waiting(3)).length, 0);
});

test('Damaged on the way: the text says that it is sent again, so it is, but not for ever', async(t) => {
    const {queue, heard, wait} = await open(t);
    let bad = 1;
    server.answers({'some_service': () => (bad-- > 0 ? refusal('error_checksum') : 'fine')});
    queue.send(3, 'some_service', {n: 1});
    await settle();
    await wait(10);
    assert.deepEqual(heard.map(([name]) => name), ['waiting', 'sent']);
    bad = 100;
    heard.length = 0;
    queue.send(3, 'some_service', {n: 2});
    await settle();
    await wait(90);
    assert.deepEqual(heard.map(([name]) => name), ['waiting', 'waiting', 'waiting', 'failed']);
    assert.equal((await queue.waiting(3)).length, 0);
});

test('A refusal is final, a busy server or database is not', async(t) => {
    const {queue, heard, wait} = await open(t);
    for (const [code, expected] of [['error_submitted', 'failed'], ['error_busy', 'waiting'], ['dmlwriteexception', 'waiting'],
        ['invalidsesskey', 'login']]) {
        heard.length = 0;
        server.answers({'some_service': refusal(code)});
        queue.send(3, 'some_service', {n: 1});
        await settle();
        assert.equal(heard[0][0], expected, code);
        server.answers({'some_service': 1});
        await wait(40);
    }
});

test('The age of events counts from the moment they are sent', async(t) => {
    const {queue, wait} = await open(t);
    server.answers({'some_service': 1});
    server.state = 'refused';
    queue.send(3, 'some_service', {events: [{type: 'played', at: Date.now()}]});
    await settle();
    await wait(100);
    server.state = 'ok';
    server.requests = [];
    await wait(40);
    const [event] = JSON.parse(server.requests[0].args.events);
    assert.ok(event.age >= 100 && event.age <= 140, String(event.age));
});

test('A saved state that is not complete is not used, and old ones go', async(t) => {
    const {queue} = await open(t, {hashes: true});
    assert.equal(await queue.checksum('abc'), 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
    await queue.keepState('a', 'text of a', 'p');
    const entry = await queue.readState('a');
    assert.deepEqual([entry.state, entry.page, entry.checksum.length], ['text of a', 'p', 64]);
    entry.state = 'text of';
    assert.equal(await queue.readState('a'), null);
    t.mock.timers.tick(31 * 24 * 3600 * 1000);
    await queue.keepState('b', 'new');
    await queue.dropState('c');
    assert.equal(await queue.readState('a') ?? null, null);
    assert.equal((await queue.readState('b')).state, 'new');
});
