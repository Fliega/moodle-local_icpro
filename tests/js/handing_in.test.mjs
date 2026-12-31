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
 * Exams: restored answers, handing in, and what happens when the server is away.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {refusal, server, settle, text, texts} from './kit/moodle.mjs';
import {RESULT, open} from './player.mjs';

const HERE = '{"0":{"answer":"here"}}';
const THERE = {0: {answer: 'there'}};

test('Work goes on with the newer answers, those of this device or those of another one', async(t) => {
    const cases = [
        // Age of the answers here and there in seconds, page that saved here, page before this one.
        [600, 30, 'a', 'b', 'there'],
        [30, 600, 'a', 'b', 'here'],
        // The server took an older answer of the same page a moment later.
        [40, 30, 'a', 'a', 'here'],
        [600, null, 'a', 'b', 'here'],
        // Stored by a version that did not know the page.
        [600, 30, undefined, '', 'there'],
    ];
    for (const [age, stateage, saved, before, expected] of cases) {
        const player = await open(t, {config: {stateage, before, state: stateage === null ? {} : THERE}, before: async(queue) => {
            const now = Date.now();
            t.mock.timers.setTime(now - age * 1000);
            await queue.keepState('3/7/tok', HERE, saved);
            t.mock.timers.setTime(now);
        }});
        assert.equal(player.made[11].answer, expected, JSON.stringify([age, stateage, saved, before]));
        t.mock.timers.reset();
    }
});

test('Two clicks on "Yes, hand in" send the answers once', async(t) => {
    const player = await open(t);
    player.made[11].answer = 'A & B';
    player.action('submit').click();
    await settle();
    const button = player.action('confirm');
    button.click();
    button.click();
    await settle(40);
    assert.deepEqual(player.handed(), [{0: 'A & B'}]);
    assert.equal(player.region('result').hidden, false);
    assert.equal(player.region('result-text').textContent, text('result_points', undefined, {raw: 1, max: 2}));
    assert.equal(player.message(), '');
});

test('Handing in waits for questions that have not started, else their restored answers would be lost', async(t) => {
    const player = await open(t, {slow: [12], config: {items: [11, 12], stateage: 5, state: {0: {answer: 'one'}, 1: {answer: 'two'}}}});
    player.action('submit').click();
    await settle();
    assert.equal(player.region('confirm').hidden, true);
    player.ready(12);
    await player.wait(1);
    assert.equal(player.region('confirm-text').textContent, texts.handin_sure);
    player.action('confirm').click();
    await settle(40);
    assert.deepEqual(player.handed(), [{0: 'one', 1: 'two'}]);
});

test('Open questions are counted before handing in, and "Go back" changes nothing', async(t) => {
    const player = await open(t, {config: {items: [11, 12]}});
    player.made[12].answer = ' [,] ';
    player.action('submit').click();
    await settle();
    assert.equal(player.region('confirm-text').textContent, text('handin_open', undefined, 2));
    player.action('cancel').click();
    assert.equal(player.region('confirm').hidden, true);
    assert.equal(player.action('submit').hidden, false);
    assert.equal(server.named('submit_attempt').length, 0);
});

for (const state of ['refused', 'down', 'garbage', 'hanging']) {
    test(`Handed in while the server is away (${state}): nothing is lost, and it arrives once`, async(t) => {
        const player = await open(t);
        player.made[11].answer = 'Chlorophyll';
        server.state = state;
        await player.handIn();
        await player.wait(25);
        assert.equal(player.message(), texts.waitingtosend);
        assert.equal(player.status(), 'offline');
        assert.equal(player.region('result').hidden, true);
        server.state = 'ok';
        server.requests = [];
        await player.wait(60);
        assert.deepEqual(player.handed(), [{0: 'Chlorophyll'}]);
        assert.equal(player.region('result').hidden, false);
    });
}

test('The login ends: the answers stay on the device and the page says what to do', async(t) => {
    const player = await open(t);
    server.state = 'loggedout';
    player.made[11].answer = 'typed after the end of the login';
    await player.wait(31);
    assert.equal(player.message(), texts.loginended);
    assert.equal(player.status(), 'login');
    const kept = await player.queue.readState('3/7/tok');
    assert.equal(JSON.parse(kept.state)[0].answer, 'typed after the end of the login');
    // Handing in keeps the answers too.
    await player.handIn();
    await settle(40);
    assert.equal((await player.queue.waiting(3)).filter((one) => one.method === 'local_icpro_submit_attempt').length, 1);
    assert.equal(player.region('result').hidden, true);
});

test('An older window is told so and no longer saves over the newer one', async(t) => {
    const player = await open(t);
    server.answers({'local_icpro_save_state': {saved: false}});
    player.made[11].answer = 'old window';
    await player.wait(31);
    assert.equal(player.message(), texts.error_session);
    const count = server.named('save_state').length;
    player.made[11].answer = 'old window again';
    await player.wait(65);
    assert.equal(server.named('save_state').length, count);
    assert.doesNotMatch((await player.queue.readState('3/7/tok')).state, /again/);
});

test('A refusal of the server is shown as text, not as HTML', async(t) => {
    const player = await open(t);
    server.answers({'local_icpro_submit_attempt': refusal('error_noattempts', 'All used <img src=x onerror=alert(1)>')});
    await player.handIn();
    await settle(40);
    assert.equal(player.message(), 'All used <img src=x onerror=alert(1)>');
    assert.equal(player.region('message').children.length, 0);
    assert.equal((await player.queue.waiting(3)).length, 0);
});

test('Points stay away while the grade is hidden or an essay waits', async(t) => {
    for (const [answer, key] of [[{status: 'hidden', raw: 0, max: 0, scaled: 0}, 'result_hidden'], [{waiting: 1}, 'result_waiting'],
        [{status: 'preview'}, 'result_preview'], [{max: 0, scaled: 0, raw: 0}, 'result_open']]) {
        const player = await open(t, {config: {limited: true}});
        server.answers({'local_icpro_submit_attempt': {...RESULT, left: 0, ...answer}});
        await player.handIn();
        await settle(40);
        assert.equal(player.region('result-text').textContent, text(key, undefined, {raw: 1, max: 2, open: 1}));
        assert.equal(player.region('result-ring').hidden, key !== 'result_preview');
        assert.equal(player.action('again').hidden, true);
        assert.equal(player.region('left').textContent, text('attemptsleft', undefined, 0));
        t.mock.timers.reset();
    }
});

test('Several questions: steps and buttons lead to the same place', async(t) => {
    const player = await open(t, {config: {items: [11, 12, 13]}});
    const now = () => document.querySelector('[data-item][aria-current="step"]').dataset.item;
    assert.equal(player.action('previous').disabled, true);
    player.action('next').click();
    await settle();
    assert.equal(now(), '1');
    document.querySelector('[data-item="2"]').click();
    await settle();
    assert.equal(now(), '2');
    assert.equal(player.action('next').disabled, true);
    assert.equal(player.region('position').textContent, text('itemof', undefined, {number: 3, count: 3}));
    assert.deepEqual([...player.region('items').children].map((item) => item.inert), [true, true, false]);
});

test('An H5P that does not start says so and does not keep the others from starting', async(t) => {
    const player = await open(t, {slow: [11], config: {items: [11, 12]}});
    await player.wait(31, 50);
    assert.equal(player.message(), texts.error_start);
    assert.ok(player.made[12]);
});
