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
 * Activities without an exam, and H5P inside of a Page: each answer is sent at once.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {server, settle, text, texts} from './kit/moodle.mjs';
import {RESULT, open} from './player.mjs';

const VERB = 'http://adlnet.gov/expapi/verbs/';
const answered = (part, raw, more = {}) => ({verb: {id: VERB + 'answered'}, object: {id: `x?subContentId=${part}`},
    result: {response: 'a', score: {raw, max: 2}}, ...more});
const practice = {config: {single: false}};

test('A finished H5P is sent at once, a part of it is not', async(t) => {
    const player = await open(t, practice);
    player.says(11, answered('q11', 1, {context: {contextActivities: {parent: [{id: 'whole'}]}}}));
    player.says(11, {verb: {id: VERB + 'interacted'}, object: {id: 'x'}});
    await settle(40);
    assert.equal(server.named('submit_attempt').length, 0);
    player.made[11].answer = 'a';
    player.says(11, answered('q11', 1));
    await settle(40);
    assert.deepEqual(player.handed(), [{0: 'a'}]);
    assert.equal(player.message(), text('attemptsaved', undefined, {raw: 1, max: 2}));
    await player.wait(7);
    assert.equal(player.message(), '');
});

test('A hidden grade shows no points in practice either', async(t) => {
    const player = await open(t, practice);
    server.answers({'local_icpro_submit_attempt': {...RESULT, status: 'hidden', raw: 0, max: 0}});
    player.says(11, answered('q11', 1));
    await settle(40);
    assert.equal(player.message(), texts.result_hidden);
});

test('An H5P in a Page goes to the grade of the page and names no points', async(t) => {
    const player = await open(t, {config: {single: false, mode: 'embedded', url: 'https://moodle.test/leaf.h5p', token: undefined}});
    server.answers({'local_icpro_sync_embedded': {stored: true}});
    player.says(11, answered('q11', 1));
    await settle(40);
    const [request] = server.named('sync_embedded');
    assert.deepEqual([request.args.cmid, request.args.url], [7, 'https://moodle.test/leaf.h5p']);
    assert.equal(player.message(), texts.status_saved);
    server.answers({'local_icpro_sync_embedded': {stored: false}});
    player.says(11, answered('q11', 1));
    await settle(40);
    assert.equal(player.message(), '');
    await player.wait(40);
    assert.equal(server.named('save_state').length, 0);
});

const REMEDIES = [{id: 1, subcontent: 'q11', minscaled: 1, title: 'Leaves: p<0.05', html: '<p>Read <a href="#">this</a></p>'},
    {id: 2, subcontent: 'q11', minscaled: 0.4, title: 'Again from the start', html: '<p>x</p>', player: '<b>H5P</b>'}];

test('Help appears after a mistake, one after the other, and the way on opens after five seconds', async(t) => {
    const player = await open(t, {config: {single: false, remediate: true}, context: {remedies: REMEDIES}});
    const [first, second] = document.querySelectorAll('[data-region="icpro-remedy"]');
    const button = (card) => card.querySelector('[data-action="icpro-continue"]');
    player.says(11, answered('q11', 2));
    assert.equal(first.hidden, true);
    player.says(11, answered('q11', 0));
    player.says(11, answered('q11', 0));
    assert.deepEqual([first.hidden, second.hidden], [false, true]);
    assert.ok(document.activeElement === first);
    assert.equal(first.querySelector('h2').textContent, 'Leaves: p<0.05');
    assert.equal(button(first).disabled, true);
    await player.wait(6);
    assert.equal(button(first).disabled, false);
    button(first).click();
    assert.deepEqual([first.hidden, second.hidden], [true, false]);
    // The linked H5P is loaded only now.
    assert.equal(second.querySelector('template'), null);
    await player.wait(6);
    button(second).click();
    assert.deepEqual([first.hidden, second.hidden], [true, true]);
});

test('The focus stays inside of the help', async(t) => {
    const player = await open(t, {config: {single: false, remediate: true}, context: {remedies: REMEDIES.slice(0, 1)}});
    player.says(11, answered('q11', 0));
    const card = document.querySelector('[data-region="icpro-remedy"]');
    const link = card.querySelector('a');
    const tab = (target, shiftKey = false) => target.dispatchEvent(new window.KeyboardEvent('keydown',
        {key: 'Tab', shiftKey, bubbles: true, cancelable: true}));
    await player.wait(6);
    link.focus();
    assert.equal(tab(link, true), false);
    const button = card.querySelector('button');
    assert.ok(document.activeElement === button);
    assert.equal(tab(button), false);
    assert.ok(document.activeElement === link);
});
