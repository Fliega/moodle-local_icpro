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
 * The small scripts: daily questions, replay, heatmap, boxes, frames, and a look at every module.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {key, load, modules, page, refusal, seen, server, settle, template, text, texts} from './kit/moodle.mjs';

const EVIL = '<img src=x onerror=alert(1)>';

test('Every module loads, and finds nothing to do on an empty page', async() => {
    assert.ok(modules().length >= 13);
    for (const name of modules()) {
        page();
        const module = await load(name);
        assert.ok(Object.keys(module).length, name);
        if (['recall', 'replay', 'check_all', 'heatmap_viewer'].includes(name)) {
            module.init();
        }
    }
    assert.deepEqual(seen.exceptions, []);
});

const deck = async() => {
    page(template('recall', {count: 2, cards: [{id: 4, question: EVIL, answer: 'p<0.05', course: 'A & B'}, {id: 5, question: 'Two?', answer: '2', course: 'BIO'}]}));
    server.answers({'local_icpro_rate_card': {left: 1}});
    (await load('recall')).init();
    const cards = () => [...document.querySelectorAll('[data-region="icpro-card"]')];
    return {cards, rate: (name) => cards()[0].querySelector(`[data-rating="${name}"]`)};
};

test('A daily question: turn, rate once, next one', async() => {
    const {cards, rate} = await deck();
    assert.equal(document.querySelectorAll('img').length, 0);
    assert.deepEqual(cards().map((card) => card.hidden), [false, true]);
    const answer = cards()[0].querySelector('[data-region="icpro-answer"]');
    assert.equal(answer.hidden, true);
    cards()[0].querySelector('[data-action="icpro-turn"]').click();
    assert.equal(answer.hidden, false);
    const button = rate('good');
    button.click();
    button.click();
    await settle();
    assert.deepEqual(server.requests.map(({args}) => args), [{id: 4, rating: 'good'}]);
    assert.equal(cards().length, 1);
    assert.ok(document.activeElement === cards()[0].querySelector('.icpro-card-question'));
    rate('again').click();
    await settle();
    assert.equal(document.querySelector('[data-region="icpro-done"]').hidden, false);
    assert.equal(document.querySelector('[data-region="icpro-left"]').textContent, '0');
});

test('A rating that failed can be given again', async() => {
    const {cards, rate} = await deck();
    server.answers({'local_icpro_rate_card': refusal('error_item')});
    rate('easy').click();
    await settle();
    assert.equal(seen.exceptions.length, 1);
    assert.equal(cards().length, 2);
    assert.equal(rate('easy').disabled, false);
});

test('The replay runs, stops at the end and begins again', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const steps = [0, 8, 9000].map((at, index) => ({index, at, clock: `0:0${index}`, kind: 'learning', text: `Step ${index}`, detail: EVIL}));
    page(template('replay', {hassteps: true, last: 2, length: '0:02', steps}));
    (await load('replay')).init();
    const range = document.querySelector('[data-region="icpro-range"]');
    const button = document.querySelector('[data-action="icpro-play"]');
    assert.equal(Number(range.value), 2);
    button.click();
    await settle();
    assert.equal(Number(range.value), 0);
    assert.equal(button.getAttribute('aria-pressed'), 'true');
    t.mock.timers.tick(1000);
    assert.equal(Number(range.value), 1);
    // A break of hours takes two seconds.
    t.mock.timers.tick(2000);
    await settle();
    assert.equal(Number(range.value), 2);
    assert.equal(button.textContent, texts.replay_play);
    button.click();
    t.mock.timers.tick(1000);
    button.click();
    t.mock.timers.tick(60000);
    assert.equal(Number(range.value), 1);
    assert.equal(document.querySelectorAll('.icpro-later').length, 1);
    assert.match(range.getAttribute('aria-valuetext'), /Step 1/);
});

test('The heatmap can be read with the arrow keys', async() => {
    const slot = (index) => `<div class="icpro-barslot" data-time="0:0${index}" data-views="${index}" data-again="0" data-left="1"></div>`;
    page(`<figure data-region="icpro-heatmap"><div class="icpro-bars" tabindex="0">${slot(1)}${slot(2)}</div><p data-region="icpro-readout"></p></figure>`);
    (await load('heatmap_viewer')).init();
    const bars = document.querySelector('.icpro-bars');
    const readout = () => document.querySelector('[data-region="icpro-readout"]').textContent;
    const at = (index) => text('heatmap_readout', undefined, {time: `0:0${index}`, views: index, again: 0, left: 1});
    for (const [name, index] of [['ArrowRight', 1], ['ArrowRight', 2], ['ArrowRight', 2], ['Home', 1], ['ArrowLeft', 1], ['End', 2]]) {
        key(bars, name);
        await settle();
        assert.equal(readout(), at(index), name);
    }
});

test('One box ticks all, and notices when one is taken out', async() => {
    page(template('convert', {hassources: true, hasquestions: true, questions: [{value: 1, name: EVIL}, {value: 2, name: 'B'}]}));
    (await load('check_all')).init();
    const [all, ...boxes] = document.querySelectorAll('[data-region="icpro-checks"] input');
    all.click();
    assert.deepEqual(boxes.map((box) => box.checked), [true, true]);
    boxes[0].click();
    assert.equal(all.checked, false);
    boxes[0].click();
    assert.equal(all.checked, true);
});

test('Frames in the texts of a course open in the player of the right activity', async() => {
    const frame = (file) => `<iframe src="https://moodle.test/h5p/embed.php?url=${encodeURIComponent('https://moodle.test/' + file)}&amp;x=1"></iframe>`;
    page(`<div id="region-main"><li class="activity" data-id="8">${frame('a & b.h5p')}</li><li class="activity" data-id="9">${frame('no.h5p')}</li>
        <iframe src="https://example.org/"></iframe></div>`);
    (await load('xapi_catcher')).init([8], false);
    const sources = () => [...document.querySelectorAll('iframe')].map((one) => one.src || one.getAttribute('src'));
    assert.equal(sources()[0], `https://moodle.test/local/icpro/player.php?id=8&url=${encodeURIComponent('https://moodle.test/a & b.h5p')}`);
    assert.match(sources()[1], /embed\.php/);
    assert.equal(sources()[2], 'https://example.org/');
});

test('A page with a message only tells its height again and again, but not for ever', async(t) => {
    t.mock.timers.enable({apis: ['setInterval']});
    page('<div class="icpro-player">No attempts left</div>');
    const told = [];
    Object.defineProperty(globalThis.window, 'parent', {configurable: true, value: {postMessage: (data) => told.push(data.action)}});
    (await load('frame')).showMessage();
    t.mock.timers.tick(60000);
    assert.equal(told.filter((name) => name === 'resize').length, 20);
    assert.equal(told[0], 'hello');
});
