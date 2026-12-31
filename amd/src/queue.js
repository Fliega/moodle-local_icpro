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
 * Keeps answers on the device until the server has taken them.
 *
 * Requests go into an IndexedDB store first and are sent from there, so they survive a reload, a closed browser and a network
 * that comes and goes. Where the browser has no IndexedDB, the queue lives in memory.
 *
 * @module     local_icpro/queue
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import Pending from 'core/pending';

const NAME = 'local_icpro';
const TIMEOUT = 20000;
const RETRY = [2000, 5000, 10000, 20000, 30000];
const DAMAGED = 3;

// Answers of the server after which the same request would fail again.
const LOGIN = ['servicerequireslogin', 'requireloginerror', 'invalidsesskey', 'sitepolicynotagreed', 'guestsarenotallowed'];

const memory = {outbox: new Map(), state: new Map()};
const listeners = [];
let database = null;
let timer = null;
let failures = 0;
let running = null;

/**
 * Open the database once.
 *
 * @returns {Promise<IDBDatabase|null>}
 */
const open = () => {
    if (!database) {
        database = new Promise((resolve) => {
            let request;
            try {
                request = window.indexedDB.open(NAME, 1);
            } catch (error) {
                resolve(null);
                return;
            }
            request.onupgradeneeded = () => {
                request.result.createObjectStore('outbox', {keyPath: 'id'});
                request.result.createObjectStore('state', {keyPath: 'id'});
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => resolve(null);
            request.onblocked = () => resolve(null);
        });
    }
    return database;
};

/**
 * Run one operation on a store.
 *
 * @param {string} store
 * @param {string} operation Name of a method of IDBObjectStore.
 * @param {*} [value]
 * @returns {Promise<*>}
 */
const run = async(store, operation, value) => {
    const db = await open();
    if (db) {
        try {
            return await new Promise((resolve, reject) => {
                const transaction = db.transaction(store, operation.startsWith('get') ? 'readonly' : 'readwrite');
                const target = transaction.objectStore(store);
                const request = value === undefined ? target[operation]() : target[operation](value);
                transaction.oncomplete = () => resolve(request.result);
                transaction.onabort = () => reject(transaction.error);
                transaction.onerror = () => reject(transaction.error);
            });
        } catch (error) {
            // The disk is full or the browser has closed the database: go on in memory.
            window.console.warn(error);
        }
    }
    const map = memory[store];
    switch (operation) {
        case 'put':
            return map.set(value.id, value) && value.id;
        case 'get':
            return map.get(value);
        case 'delete':
            return map.delete(value);
        default:
            return Array.from(map.values());
    }
};

/**
 * All entries of a store, those of memory included.
 *
 * @param {string} store
 * @returns {Promise<Object[]>}
 */
const all = async(store) => {
    const list = await run(store, 'getAll');
    memory[store].forEach((entry) => {
        if (!list.some((other) => other.id === entry.id)) {
            list.push(entry);
        }
    });
    return list;
};

/**
 * SHA-256 of a text, or an empty text where the browser offers no way to calculate it (pages without HTTPS).
 *
 * @param {string} text
 * @returns {Promise<string>}
 */
export const checksum = async(text) => {
    if (!window.crypto || !window.crypto.subtle) {
        return '';
    }
    const bytes = await window.crypto.subtle.digest('SHA-256', new TextEncoder().encode(text));
    return Array.from(new Uint8Array(bytes)).map((byte) => byte.toString(16).padStart(2, '0')).join('');
};

/**
 * Random id for a request.
 *
 * @returns {string}
 */
export const createId = () => {
    const bytes = window.crypto.getRandomValues(new Uint8Array(16));
    return Array.from(bytes).map((byte) => byte.toString(16).padStart(2, '0')).join('');
};

/**
 * Be told about changes: "waiting", "sent", "login", "failed".
 *
 * @param {Function} listener Gets the name, the entry and the answer or error.
 */
export const listen = (listener) => listeners.push(listener);

const tell = (name, entry, detail) => listeners.forEach((listener) => listener(name, entry, detail));

/**
 * Whether the server refused a request because the login has ended.
 *
 * @param {Object} error
 * @returns {boolean}
 */
export const needsLogin = (error) => LOGIN.includes(error && error.errorcode);

/**
 * Send one request. The module core/ajax opens the login page when the login has ended,
 * and the exam with its answers would be gone from the screen. So this one asks the server itself.
 *
 * @param {string} methodname
 * @param {Object} args
 * @returns {Promise<Object>}
 */
export const call = async(methodname, args) => {
    const pending = new Pending('local_icpro/queue:call');
    const abort = new AbortController();
    const clock = setTimeout(() => abort.abort(), TIMEOUT);
    try {
        const response = await fetch(`${M.cfg.wwwroot}/lib/ajax/service.php?sesskey=${M.cfg.sesskey}&info=${methodname}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
            signal: abort.signal,
        });
        const answers = await response.json();
        const answer = Array.isArray(answers) ? answers[0] : answers;
        if (answer.error) {
            const problem = answer.exception || {message: answer.error, errorcode: answer.errorcode};
            throw Object.assign(new Error(problem.message), {errorcode: problem.errorcode});
        }
        return answer.data;
    } finally {
        pending.resolve();
        clearTimeout(clock);
    }
};

/**
 * Send one entry of the outbox.
 *
 * @param {Object} entry
 * @returns {Promise<boolean>} Whether the next entry can follow.
 */
const deliver = async(entry) => {
    const args = {...entry.args};
    if (args.events) {
        // The age of events counts from the moment they are sent.
        const now = Date.now();
        args.events = JSON.stringify(args.events.map((event) => ({...event, age: Math.round((now - event.at) / 1000)})));
        args.checksum = await checksum(args.events);
    }
    try {
        const answer = await call(entry.method, args);
        await run('outbox', 'delete', entry.id);
        memory.outbox.delete(entry.id);
        failures = 0;
        tell('sent', entry, answer);
        return true;
    } catch (error) {
        const code = error && error.errorcode;
        if (needsLogin(error)) {
            tell('login', entry, error);
            return false;
        }
        if (code === 'error_checksum' && (entry.damaged || 0) < DAMAGED) {
            // Something on the way has changed the text. The copy here is complete.
            await run('outbox', 'put', {...entry, damaged: (entry.damaged || 0) + 1});
            failures++;
            tell('waiting', entry, error);
            return false;
        }
        if (code && code !== 'error_busy' && !/^(dml|ddl)/.test(code)) {
            // The server has read the request and said no. Sending it again would not help.
            await run('outbox', 'delete', entry.id);
            memory.outbox.delete(entry.id);
            tell('failed', entry, error);
            return true;
        }
        failures++;
        tell('waiting', entry, error);
        return false;
    }
};

/**
 * Send everything that waits, in the order it came in.
 *
 * @param {number} userid Entries of other people who use this device stay where they are.
 */
const work = async(userid) => {
    const list = (await all('outbox')).filter((entry) => entry.userid === userid);
    list.sort((a, b) => a.created - b.created);
    for (const entry of list) {
        if (!await deliver(entry)) {
            clearTimeout(timer);
            timer = setTimeout(() => flush(userid), RETRY[Math.min(failures, RETRY.length) - 1] || RETRY[0]);
            return;
        }
    }
};

/**
 * Send what waits. Only one tab does it at a time.
 *
 * @param {number} userid
 * @returns {Promise<void>}
 */
export const flush = (userid) => {
    if (!running) {
        const job = () => work(userid);
        running = (navigator.locks ? navigator.locks.request(NAME, job) : job()).catch(window.console.error).finally(() => {
            running = null;
        });
    }
    return running;
};

/**
 * Put a request into the outbox and send it as soon as possible.
 *
 * @param {number} userid
 * @param {string} method
 * @param {Object} args
 * @param {Object} [note] Anything the listener wants to have back.
 * @returns {Promise<void>}
 */
export const send = async(userid, method, args, note = {}) => {
    await run('outbox', 'put', {id: createId(), userid, method, args, note, created: Date.now()});
    if (running) {
        await running;
    }
    return flush(userid);
};

/**
 * Number of requests that wait.
 *
 * @param {number} userid
 * @returns {Promise<Object[]>}
 */
export const waiting = async(userid) => (await all('outbox')).filter((entry) => entry.userid === userid);

/**
 * Keep the state of a session on the device.
 *
 * @param {string} id
 * @param {string} state
 * @param {string} [page] Name of the window.
 * @returns {Promise<void>}
 */
export const keepState = async(id, state, page = '') => {
    // The time is that of the state, not that of the end of the calculation.
    const time = Date.now();
    await run('state', 'put', {id, state, page, time, checksum: await checksum(state)});
};

/**
 * State of a session, if it is there and complete.
 *
 * @param {string} id
 * @returns {Promise<Object|null>}
 */
export const readState = async(id) => {
    const entry = await run('state', 'get', id);
    return entry && entry.checksum === await checksum(entry.state) ? entry : null;
};

/**
 * Forget the state of a session, and those of sessions nobody has touched for a month.
 *
 * @param {string} [id]
 */
export const dropState = async(id) => {
    const limit = Date.now() - 30 * 24 * 3600 * 1000;
    for (const entry of await all('state')) {
        if (entry.id === id || entry.time < limit) {
            await run('state', 'delete', entry.id);
            memory.state.delete(entry.id);
        }
    }
};
