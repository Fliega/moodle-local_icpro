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
 * Exam mode: what is blocked, what is noted, and when it ends.
 *
 * @module     local_icpro/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, page, seen, send, server, settle, template, texts} from './kit/moodle.mjs';

const LOG = 1;
const STRICT = 2;
const SEB = 3;

const open = async(t, level, {fullscreen = true} = {}) => {
    t.mock.timers.enable({apis: ['setTimeout', 'Date'], now: 1800000000000});
    page(template('player', {items: [], title: 'Exam: A & B', overlay: level >= STRICT, json: '{}'}));
    window.console = {...console, error: () => undefined, warn: () => undefined};
    document.hasFocus = () => true;
    document.fullscreenEnabled = fullscreen;
    const change = (element) => {
        document.fullscreenElement = element;
        send(document, 'fullscreenchange');
    };
    document.documentElement.requestFullscreen = async() => change(document.documentElement);
    document.exitFullscreen = async() => change(null);
    await (await load('texts')).load();
    const lockdown = await load('lockdown');
    const noted = [];
    const ready = lockdown.init(level, (type, duration) => noted.push(duration === undefined ? type : `${type} ${duration}`));
    await settle();
    return {lockdown, noted, ready, change, overlay: document.querySelector('[data-region="icpro-overlay"]'),
        begin: async() => {
            document.querySelector('[data-action="icpro-start"]').click();
            await settle();
        }};
};

test('"Log only" notes and blocks nothing', async(t) => {
    const {noted, ready} = await open(t, LOG);
    await ready;
    assert.equal(send(document.body, 'copy'), true);
    assert.equal(send(document.body, 'keydown', {key: 'p', ctrlKey: true}), true);
    assert.deepEqual(noted, ['started', 'copy']);
});

test('"Strict" begins with the rules, in full screen, and blocks copying, printing and the context menu', async(t) => {
    const {lockdown, noted, begin, overlay} = await open(t, STRICT);
    assert.deepEqual(noted, []);
    assert.equal(overlay.hidden, false);
    await begin();
    assert.equal(overlay.hidden, true);
    for (const name of ['copy', 'cut', 'paste', 'contextmenu']) {
        assert.equal(send(document.body, name), false, name);
    }
    assert.equal(send(document.body, 'keydown', {key: 'P', metaKey: true}), false);
    assert.equal(send(document.body, 'keydown', {key: 'a', ctrlKey: true}), true);
    assert.deepEqual(noted, ['started', 'copy', 'copy', 'paste', 'contextmenu', 'print']);
    lockdown.finish();
    assert.equal(send(document.body, 'copy'), true);
    assert.equal(document.fullscreenElement, null);
    assert.equal(noted.length, 6);
});

test('Leaving full screen covers the questions until it is back', async(t) => {
    const {noted, begin, change, overlay} = await open(t, STRICT);
    await begin();
    change(null);
    assert.equal(overlay.hidden, false);
    assert.equal(overlay.querySelector('h2').textContent, texts.fullscreenleft);
    assert.ok(document.activeElement === overlay.querySelector('button'));
    await begin();
    assert.equal(overlay.hidden, true);
    assert.deepEqual(noted, ['started', 'fullscreenexit']);
});

test('A phone without full screen can take the exam, and the teacher can see it', async(t) => {
    const {noted, begin, ready, overlay} = await open(t, STRICT, {fullscreen: false});
    await begin();
    await ready;
    assert.equal(overlay.hidden, true);
    assert.deepEqual(noted, ['nofullscreen', 'started']);
});

test('Another tab or window is noted once, with its time', async(t) => {
    const {noted} = await open(t, LOG);
    let hidden = true;
    Object.defineProperty(document, 'hidden', {configurable: true, get: () => hidden});
    send(document, 'visibilitychange');
    t.mock.timers.tick(8000);
    hidden = false;
    send(document, 'visibilitychange');
    document.hasFocus = () => false;
    window.dispatchEvent(new window.Event('blur'));
    t.mock.timers.tick(200);
    t.mock.timers.tick(3000);
    document.hasFocus = () => true;
    window.dispatchEvent(new window.Event('focus'));
    t.mock.timers.tick(200);
    // From a frame of the page to another one is no other window.
    window.dispatchEvent(new window.Event('blur'));
    t.mock.timers.tick(200);
    assert.deepEqual(noted, ['started', 'tabhidden 8', 'blur 3']);
});

test('Safe Exam Browser gets in with its key only', async(t) => {
    const {lockdown, overlay} = await open(t, SEB);
    assert.equal(overlay.hidden, true);
    await lockdown.checkBrowser({cmid: 7});
    assert.equal(server.requests.length, 0);
    window.SafeExamBrowser = {security: {configKey: 'abc', updateKeys: (done) => done()}};
    server.answers({'local_icpro_verify_seb': ({hash}) => ({allowed: hash === 'def'})});
    window.crypto = {getRandomValues: (list) => crypto.getRandomValues(list)};
    await lockdown.checkBrowser({cmid: 7});
    await settle();
    assert.deepEqual(seen.went, []);
    window.SafeExamBrowser.security.configKey = 'def';
    await lockdown.checkBrowser({cmid: 7});
    await settle();
    assert.deepEqual(seen.went, ['reload']);
    server.state = 'garbage';
    await lockdown.checkBrowser({cmid: 7});
    await settle();
    assert.equal(seen.went.length, 1);
});
