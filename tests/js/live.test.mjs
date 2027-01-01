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
 * Live rounds: the screen in the room and the phones.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, page, seen, server, settle, template, text, texts} from './kit/moodle.mjs';

const EVIL = '<img src=x onerror=alert(1)>';
const LOBBY = {state: 0, position: 0, count: 2, seconds: 20, left: 0, text: '', options: [], single: false, correct: []};
const QUESTION = {...LOBBY, state: 1, left: 20, text: 'Is p<0.05 & small?', options: ['Yes', 'A & B', EVIL], single: true};
const REVEAL = {...QUESTION, state: 2, left: 0, correct: [1]};

const clock = (t) => {
    t.mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1800000000000});
    return async(seconds) => {
        for (let i = 0; i < seconds * 10; i++) {
            t.mock.timers.tick(100);
            await settle(2);
        }
        await settle();
    };
};
const region = (name) => document.querySelector(`[data-region="${name}"]`);

/** A phone in a round. */
const phone = async(t, state = QUESTION) => {
    const wait = clock(t);
    page(template('live_join', {playing: true}));
    const now = {joined: true, answered: 0, points: 0, score: 0, rank: 0, ...state};
    server.answers({'live_state': () => now, 'live_answer': () => {
        now.answered = 1;
        return {accepted: true};
    }});
    const {play} = await load('live_classroom');
    play(5);
    await settle();
    const buttons = () => [...region('options').children];
    return {wait, now, buttons, answers: () => server.named('live_answer').map(({args}) => args.chosen),
        marked: () => buttons().map((button) => button.getAttribute('aria-pressed')).join()};
};

/** The screen in the room. */
const screen = async(t, state = LOBBY) => {
    const wait = clock(t);
    page(template('live_host', {title: 'Cells', pin: '123 456', address: 'x', code: ''}));
    const now = {players: 0, answered: 0, votes: [], ranking: [], ...state};
    let end = Date.now() + 1000 * now.left;
    server.answers({'live_state': () => ({...now, left: now.state === 1 ? Math.max(0, Math.ceil((end - Date.now()) / 1000)) : 0}),
        'live_control': ({action}) => {
        if (action === 'next') {
            end = Date.now() + 20000;
        }
        Object.assign(now, {next: QUESTION, reveal: {...REVEAL, votes: [0, 1, 0]}, end: {state: 4}}[action] ?? {});
        return {state: now.state};
    }});
    const {host} = await load('live_classroom');
    host(5, 'https://moodle.test/back');
    await settle();
    return {wait, now, controls: () => server.named('live_control').map(({args}) => args.action),
        next: document.querySelector('[data-action="next"]')};
};

test('One tap answers a question with one right option', async(t) => {
    const {buttons, answers} = await phone(t);
    assert.equal(region('text').textContent, 'Is p<0.05 & small?');
    assert.equal(document.querySelectorAll('img').length, 0);
    buttons()[1].click();
    buttons()[2].click();
    await settle();
    assert.deepEqual(answers(), ['1']);
    assert.equal(region('message').textContent, texts.live_sent);
});

test('After a failed answer another tap counts alone, and the same option can be sent again', async(t) => {
    const {buttons, answers, marked, wait} = await phone(t);
    server.state = 'refused';
    buttons()[0].click();
    await settle();
    assert.equal(region('problem').hidden, false);
    assert.equal(marked(), 'true,false,false');
    server.requests = [];
    server.state = 'ok';
    buttons()[1].click();
    await settle();
    assert.deepEqual(answers(), ['1']);
    await wait(2);
    assert.equal(region('problem').hidden, true);
});

test('The same option again after a failure is sent and not taken back', async(t) => {
    const {buttons, answers} = await phone(t);
    server.state = 'down';
    buttons()[2].click();
    await settle();
    server.requests = [];
    server.state = 'ok';
    buttons()[2].click();
    await settle();
    assert.deepEqual(answers(), ['2']);
});

test('With several right options the choice is sent with a button, once', async(t) => {
    const {buttons, answers} = await phone(t, {...QUESTION, single: false});
    const send = document.querySelector('[data-action="send"]');
    assert.equal(send.hidden, true);
    buttons()[0].click();
    buttons()[1].click();
    buttons()[0].click();
    buttons()[2].click();
    assert.equal(send.hidden, false);
    send.click();
    send.click();
    await settle();
    assert.deepEqual(answers(), ['1,2']);
});

test('A server that does not answer: the phone says so and shows the current question when it is back', async(t) => {
    const {now, wait} = await phone(t);
    server.state = 'hanging';
    await wait(25);
    assert.equal(region('problem').hidden, false);
    Object.assign(now, {position: 1, text: 'Next one'});
    server.state = 'ok';
    await wait(25);
    assert.equal(region('problem').hidden, true);
    assert.equal(region('text').textContent, 'Next one');
});

test('Results on the phone, and a person who was removed gets the page for the name', async(t) => {
    const {now, wait} = await phone(t);
    Object.assign(now, REVEAL, {points: 900, score: 1700, rank: 2});
    await wait(2);
    assert.equal(region('message').textContent, text('live_right', undefined, now));
    Object.assign(now, {state: 3});
    await wait(2);
    assert.equal(region('message').textContent, text('live_final', undefined, now));
    now.joined = false;
    await wait(2);
    assert.deepEqual(seen.went.slice(0, 1), ['reload']);
});

test('Names in the room are text, and a name can be removed', async(t) => {
    const {now, wait} = await screen(t, {...LOBBY, players: 2, ranking: [{id: 1, name: EVIL, score: 0}, {id: 2, name: 'A & B', score: 0}]});
    assert.equal(region('names').querySelectorAll('img').length, 0);
    assert.equal(region('names').children.length, 2);
    const button = region('names').children[0].querySelector('button');
    assert.equal(button.getAttribute('aria-label'), `${texts.live_remove}: ${EVIL}`);
    button.click();
    await settle();
    assert.deepEqual(server.named('live_control').map(({args}) => [args.action, args.playerid]), [['remove', 1]]);
    now.ranking = now.ranking.slice(1);
    await wait(2);
    assert.deepEqual([...region('names').children].map((item) => item.dataset.id), ['2']);
});

test('When the time is over the answer appears by itself, after one request', async(t) => {
    const {controls, wait} = await screen(t, {...QUESTION, left: 3, players: 2});
    await wait(2);
    assert.deepEqual(controls(), []);
    await wait(20);
    assert.deepEqual(controls(), ['reveal']);
    assert.deepEqual([...region('options').children].map((item) => item.classList.contains('icpro-right')), [false, true, false]);
});

test('The network fails when the time is over: the screen tries again without a dialog', async(t) => {
    const {now, controls, wait} = await screen(t, {...QUESTION, left: 3, players: 2});
    await wait(2);
    server.state = 'refused';
    await wait(6);
    assert.equal(seen.exceptions.length, 0);
    assert.equal(region('problem').hidden, false);
    server.state = 'ok';
    server.requests = [];
    await wait(15);
    assert.deepEqual(controls(), ['reveal']);
    assert.equal(document.querySelector('[data-region="icpro-live"]').dataset.state, 'reveal');
});

test('Everybody has answered: the answer comes at once', async(t) => {
    const {now, controls, wait} = await screen(t, {...QUESTION, players: 2, answered: 1});
    await wait(2);
    assert.deepEqual(controls(), []);
    now.answered = 2;
    await wait(3);
    assert.deepEqual(controls(), ['reveal']);
});

test('A failed click is reported, and the button works again', async(t) => {
    const {next, controls, wait} = await screen(t);
    server.state = 'refused';
    next.click();
    assert.equal(next.disabled, true);
    await settle();
    assert.equal(seen.exceptions.length, 1);
    assert.equal(next.disabled, false);
    server.state = 'ok';
    server.requests = [];
    next.click();
    await wait(1);
    assert.deepEqual(controls(), ['next']);
});

test('The podium shows three winners and the others below, and the end leads back', async(t) => {
    const ranking = ['Ann', 'Ben', 'Cem', 'Dua'].map((name, index) => ({id: index, name, score: 900 - index}));
    const {now, wait, next} = await screen(t, {...LOBBY, state: 3, ranking});
    const names = (list) => [...region(list).children].map((item) => item.firstElementChild.textContent);
    assert.deepEqual([names('podium'), names('rest')], [['Ann', 'Ben', 'Cem'], ['Dua']]);
    assert.equal(next.hidden, true);
    now.state = 4;
    await wait(2);
    assert.deepEqual(seen.went, ['https://moodle.test/back']);
});
