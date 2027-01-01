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
 * Player: restores the saved state, starts the H5P and hands in the answers.
 *
 * @module     local_icpro/player
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {load as loadTexts, text as textOf} from 'local_icpro/texts';
import Pending from 'core/pending';
import * as Frame from 'local_icpro/frame';
import * as Queue from 'local_icpro/queue';
import * as Lockdown from 'local_icpro/lockdown';
import * as Remediation from 'local_icpro/micro_remediation';
import * as Telemetry from 'local_icpro/telemetry';

const SAVE_LOCAL = 5000;
const SAVE_SERVER = 30000;
const UPLOAD = 60000;
const UPLOAD_AGAIN = 10000;
const UPLOAD_PATIENCE = 5000;
const FINISHED = ['answered', 'completed'];

const started = Date.now();
const states = {};
const starts = [];
const recordings = new Map();
const uploads = new Map();
const frames = [];
let config = null;
let root = null;
let shown = 0;
let finished = false;
let older = false;
let savedLocal = '';
let savedServer = '';

const region = (name) => root.querySelector(`[data-region="icpro-${name}"]`);
const action = (name) => root.querySelector(`[data-action="icpro-${name}"]`);

/**
 * Id under which the state is kept on this device.
 *
 * @returns {string}
 */
const stateId = () => [config.userid, config.cmid, config.token].join('/');

/**
 * Show how the connection is.
 *
 * @param {string} name saved, offline, login or failed.
 */
const showStatus = (name) => {
    const chip = region('status');
    if (!chip || chip.dataset.status === name) {
        return;
    }
    chip.dataset.status = name;
    region('status-text').textContent = textOf('status_' + name);
};

/**
 * Show a message below the bar.
 *
 * @param {string} text
 * @param {string} type Name of a Bootstrap colour.
 */
const showMessage = (text, type = 'info') => {
    const box = region('message');
    box.className = 'icpro-message alert alert-' + type;
    box.textContent = text;
    box.hidden = !text;
};

/**
 * Window an item runs in.
 *
 * @param {number} index
 * @returns {Window}
 */
const frameOf = (index) => {
    const iframe = region('items').children[index].querySelector('iframe.h5p-iframe');
    return iframe ? iframe.contentWindow : window;
};

/**
 * H5P of an item.
 *
 * @param {number} index
 * @returns {Object|undefined}
 */
const instanceOf = (index) => {
    const frame = frames[index];
    const list = (frame && frame.H5P && frame.H5P.instances) || [];
    return list.find((instance) => Number(instance.contentId) === config.items[index]);
};

/**
 * Wait until an H5P has started.
 *
 * @param {number} index
 * @returns {Promise<boolean>}
 */
const whenReady = async(index) => {
    for (let i = 0; i < 600; i++) {
        frames[index] = frameOf(index);
        if (instanceOf(index)) {
            return true;
        }
        await new Promise((resolve) => setTimeout(resolve, 50));
    }
    return false;
};

/**
 * The last button of a question set asks to hand in. By itself it would only hide the questions.
 *
 * @param {number} index
 */
const joinFinish = (index) => {
    (frames[index].H5P.icpro || []).filter((part) => part.name === 'H5P.QuestionSet').forEach(({instance}) => {
        const move = instance.moveQuestion;
        if (typeof move !== 'function') {
            return;
        }
        instance.moveQuestion = function(direction) {
            const state = instance.getCurrentState();
            if (state.answers && state.progress + direction >= state.answers.length) {
                // With several items, the learner goes on to the next one first.
                if (index < config.items.length - 1) {
                    show(index + 1);
                } else {
                    ask();
                }
                return undefined;
            }
            return move.call(instance, direction);
        };
    });
};

/**
 * Bring one item to life.
 *
 * @param {number} index
 * @returns {Promise<void>}
 */
const begin = async(index) => {
    const holder = region('items').children[index];
    const pending = new Pending('local_icpro/player:start');
    window.H5P.init(holder);
    if (await whenReady(index)) {
        const frame = frames[index];
        if (frame !== window) {
            Lockdown.watch(frame.document);
        }
        Telemetry.attach(frame);
        attachRecorders(index);
        if (config.single) {
            joinFinish(index);
        }
        holder.classList.add('icpro-ready');
    } else {
        showMessage(textOf('error_start'), 'danger');
    }
    pending.resolve();
};

/**
 * Start one item, once.
 *
 * @param {number} index
 * @returns {Promise<void>} Resolves when the item is ready, also for those who ask later.
 */
const start = (index) => {
    if (!starts[index]) {
        starts[index] = begin(index);
    }
    return starts[index];
};

/**
 * Start all items, one after the other.
 */
const startAll = async() => {
    for (let index = 0; index < config.items.length; index++) {
        await start(index);
    }
};

/**
 * Send one recording.
 *
 * @param {Object} entry
 * @returns {Promise<Object>} Answer of the server, empty without one.
 */
const post = async(entry) => {
    const abort = new AbortController();
    const clock = setTimeout(() => abort.abort(), UPLOAD);
    const form = new FormData();
    form.append('id', config.cmid);
    form.append('token', config.token);
    form.append('item', entry.index);
    form.append('subcontent', entry.id);
    form.append('sesskey', M.cfg.sesskey);
    form.append('recording', entry.data, 'recording.wav');
    try {
        const response = await fetch(M.cfg.wwwroot + '/local/icpro/upload.php',
            {method: 'POST', body: form, signal: abort.signal});
        return await response.json() || {};
    } catch (error) {
        // No connection, or the page of a server in trouble instead of an answer: nothing a learner could use.
        window.console.warn(error);
        return {};
    } finally {
        clearTimeout(clock);
    }
};

/**
 * Send the newest recording of a part. It stays in memory until the server has taken it.
 *
 * @param {string} key
 * @returns {Promise<void>}
 */
const deliver = async(key) => {
    let entry = null;
    let answer = {};
    // Somebody may record again while the last one is on its way. The last one to arrive counts, so they go one by one.
    while (entry !== recordings.get(key)) {
        entry = recordings.get(key);
        answer = await post(entry);
    }
    if (answer.stored) {
        recordings.delete(key);
        showMessage(textOf('recordingsaved'), 'success');
    } else if (Queue.needsLogin(answer)) {
        askForLogin();
        showMessage(textOf('recordinglogin'), 'warning');
    } else if (answer.error) {
        // The server has said no. The same recording would be refused again.
        recordings.delete(key);
        showMessage(textOf('recordingfailed', answer.error), 'danger');
    } else {
        showMessage(textOf('recordingwaits'), 'warning');
        clearTimeout(entry.timer);
        entry.timer = setTimeout(() => upload(key), UPLOAD_AGAIN);
    }
};

/**
 * Send a recording, unless that is already happening.
 *
 * @param {string} key
 * @returns {Promise<void>}
 */
const upload = (key) => {
    if (!uploads.has(key) && recordings.has(key) && !finished) {
        uploads.set(key, deliver(key).finally(() => uploads.delete(key)));
    }
    return uploads.get(key);
};

/**
 * Upload recordings of an Audio Recorder as soon as they are ready.
 *
 * @param {number} index
 */
const attachRecorders = (index) => {
    if (config.mode !== 'activity') {
        return;
    }
    (frames[index].H5P.icpro || []).filter((part) => part.name === 'H5P.AudioRecorder').forEach((part) => {
        part.instance.recorder.on('wav-delivered', (event) => {
            const key = index + '/' + part.id;
            recordings.set(key, {index, id: part.id, data: event.data, timer: null});
            upload(key);
        });
    });
};

/**
 * State of all items.
 *
 * @returns {string}
 */
const collectState = () => {
    config.items.forEach((cid, index) => {
        const instance = instanceOf(index);
        if (instance && typeof instance.getCurrentState === 'function') {
            const state = instance.getCurrentState();
            if (state !== undefined) {
                states[index] = state;
            }
        }
    });
    return JSON.stringify(states);
};

/**
 * The login has ended. The answers stay on this device until the learner is back.
 */
const askForLogin = () => {
    if (config.mode === 'activity' && !finished) {
        saveLocal().catch(window.console.error);
    }
    showStatus('login');
    showMessage(textOf('loginended'), 'warning');
};

/**
 * Keep the state on this device.
 *
 * @returns {Promise<string>} The state.
 */
const saveLocal = async() => {
    const state = collectState();
    if (state !== savedLocal && !older) {
        savedLocal = state;
        await Queue.keepState(stateId(), state, config.page);
    }
    return state;
};

/**
 * Keep the state on the server, for a change of the device.
 */
const saveServer = async() => {
    const state = config.offline ? await saveLocal() : collectState();
    if (state === savedServer || finished || older) {
        return;
    }
    try {
        const answer = await Queue.call('local_icpro_save_state', {
            cmid: config.cmid,
            token: config.token,
            state,
            checksum: await Queue.checksum(state),
            page: config.page,
        });
        if (finished) {
            return;
        }
        older = !answer.saved;
        if (older) {
            showStatus('failed');
            showMessage(textOf('error_session'), 'warning');
            return;
        }
        savedServer = state;
        showStatus('saved');
    } catch (error) {
        if (Queue.needsLogin(error)) {
            askForLogin();
            return;
        }
        showStatus(error.errorcode ? 'failed' : 'offline');
    }
};

/**
 * Save again and again.
 *
 * @param {Function} job
 * @param {number} pause
 */
const repeat = (job, pause) => setTimeout(async() => {
    if (!finished) {
        try {
            await job();
        } catch (error) {
            window.console.error(error);
        }
        repeat(job, pause);
    }
}, pause);

/**
 * Whether the state on this device is newer than the one of the server.
 *
 * The clocks of the two may differ, so the ages are compared. The page before this one saved to both, first here and then there;
 * when it was a page of this device, nothing newer can be on the server.
 *
 * @param {Object} local
 * @returns {boolean}
 */
const isNewer = (local) => config.stateage === null || (local.page && local.page === config.before)
    || Date.now() - local.time <= config.stateage * 1000;

/**
 * Take over the state of the last visit: the newer one of this device and of the server.
 */
const restore = async() => {
    let state = config.state;
    if (config.token) {
        const local = await Queue.readState(stateId());
        if (local && isNewer(local)) {
            state = JSON.parse(local.state);
        }
    }
    Object.keys(state).forEach((index) => {
        const content = window.H5PIntegration.contents['cid-' + config.items[index]];
        if (content) {
            states[index] = state[index];
            content.contentUserData = [{state: JSON.stringify(state[index])}];
        }
    });
    if (Object.keys(states).length) {
        Telemetry.add('resumed');
    }
};

/**
 * All statements of a content and of what is inside of it.
 *
 * @param {Object} data Result of getXAPIData().
 * @returns {Object[]}
 */
const flatten = (data) => (data && data.statement ? [data.statement] : [])
    .concat(...((data && data.children) || []).map(flatten));

/**
 * Statements of one item.
 *
 * @param {number} index
 * @param {Object} [statement] For content types that only send events.
 * @returns {Object[]}
 */
const statementsOf = (index, statement) => {
    const instance = instanceOf(index);
    if (instance && typeof instance.getXAPIData === 'function') {
        return flatten(instance.getXAPIData());
    }
    return statement ? [statement] : [];
};

/**
 * Put the answers into the outbox.
 *
 * @param {Object} statements Lists by item.
 */
const submit = async(statements) => {
    const text = JSON.stringify(statements);
    Telemetry.flush();
    await Queue.send(config.userid, 'local_icpro_submit_attempt', {
        cmid: config.cmid,
        token: config.token,
        submissionid: Queue.createId(),
        statements: text,
        duration: Math.round((Date.now() - started) / 1000) + config.worked,
        checksum: await Queue.checksum(text),
    }, {token: config.token});
};

/**
 * Show the result of the attempt.
 *
 * @param {Object} answer
 */
const showResult = async(answer) => {
    const panel = region('result');
    const percent = Math.round(answer.scaled * 100);
    panel.style.setProperty('--icpro-share', percent);
    // A share of the points would mislead as long as a teacher has to grade a part.
    const open = answer.status === 'hidden' || !answer.max || answer.waiting > 0;
    region('result-percent').textContent = open ? '' : percent + ' %';
    region('result-ring').hidden = open;
    const key = {hidden: 'result_hidden', preview: 'result_preview'}[answer.status]
        || (answer.waiting ? 'result_waiting' : 'result_points');
    region('result-text').textContent = textOf(answer.max || key === 'result_hidden' ? key : 'result_open',
        {raw: answer.raw, max: answer.max, open: answer.waiting});
    action('again').hidden = answer.left === 0;
    if (region('left')) {
        region('left').textContent = textOf('attemptsleft', answer.left);
    }
    panel.hidden = false;
    region('items').hidden = true;
    [region('controls'), region('confirm')].forEach((element) => {
        if (element) {
            element.hidden = true;
        }
    });
    panel.focus();
};

/**
 * Hand in everything at once.
 */
const handIn = async() => {
    if (finished) {
        return;
    }
    const pending = new Pending('local_icpro/player:handin');
    region('confirm').hidden = true;
    action('submit').disabled = true;
    finished = true;
    const statements = {};
    config.items.forEach((cid, index) => {
        statements[index] = statementsOf(index);
    });
    region('items').inert = true;
    await submit(statements);
    pending.resolve();
};

/**
 * Ask before handing in, on the page itself: a window of the browser would end the full screen.
 */
const ask = async() => {
    if (finished) {
        return;
    }
    const button = action('submit');
    button.disabled = true;
    // An item that has not started yet cannot tell its restored answers.
    await startAll();
    // One more try for recordings that are not on the server yet.
    await Promise.race([
        Promise.all(Array.from(recordings.keys()).map(upload)),
        new Promise((resolve) => setTimeout(resolve, UPLOAD_PATIENCE)),
    ]);
    button.disabled = false;
    const open = config.items.reduce((sum, cid, index) => {
        const list = statementsOf(index).filter((statement) => statement.result);
        const parts = list.length > 1 ? list.slice(1) : list;
        // Gaps without a text still have separators between them.
        const empty = parts.filter((part) => !String(part.result.response || '').replaceAll('[,]', '').trim());
        return sum + (parts.length ? empty.length : 1);
    }, 0);
    region('confirm-text').textContent = (recordings.size ? textOf('handin_recording') + ' ' : '')
        + textOf(open ? 'handin_open' : 'handin_sure', open);
    region('confirm').hidden = false;
    action('submit').hidden = true;
    action('confirm').focus();
};

/**
 * Show one item of several.
 *
 * @param {number} index
 */
const show = async(index) => {
    if (index < 0 || index >= config.items.length) {
        return;
    }
    shown = index;
    Array.from(region('items').children).forEach((child, number) => {
        child.classList.toggle('icpro-away', number !== index);
        child.inert = number !== index;
    });
    root.querySelectorAll('[data-item]').forEach((button) => {
        const own = Number(button.dataset.item) === index;
        button.classList.toggle('active', own);
        if (own) {
            button.setAttribute('aria-current', 'step');
        } else {
            button.removeAttribute('aria-current');
        }
    });
    if (action('previous')) {
        action('previous').disabled = index === 0;
        action('next').disabled = index === config.items.length - 1;
        region('position').textContent = textOf('itemof', {number: index + 1, count: config.items.length});
    }
    await start(index);
    const frame = frames[index];
    if (frame && frame.H5P) {
        // An item that started while it was hidden has measured nothing.
        frame.H5P.trigger(instanceOf(index), 'resize');
    }
    Frame.announce(root);
};

/**
 * React to the statements of the H5P.
 *
 * @param {Object} event
 * @param {Object} instance
 */
const handleStatement = async(event, instance) => {
    const statement = event && event.data && event.data.statement;
    if (!statement || !statement.verb || finished) {
        return;
    }
    if (config.mode === 'activity') {
        Telemetry.addStatement(statement);
    }
    const verb = statement.verb.id.split('/').pop();
    const index = Math.max(0, config.items.indexOf(Number(instance && instance.contentId)));
    root.querySelectorAll(`[data-item="${index}"]`).forEach((button) => button.classList.add('icpro-touched'));
    if (!FINISHED.includes(verb) || !statement.result) {
        return;
    }
    const score = statement.result.score;
    if (config.remediate && score && score.max) {
        Remediation.check(Telemetry.partOf(statement), score.raw / score.max);
    }
    const parents = statement.context && statement.context.contextActivities && statement.context.contextActivities.parent;
    const isPart = parents && parents[0] && parents[0].id;
    if (config.single || isPart) {
        return;
    }
    const list = statementsOf(index, statement);
    if (config.mode === 'embedded') {
        const text = JSON.stringify(list);
        await Queue.send(config.userid, 'local_icpro_sync_embedded', {
            cmid: config.cmid,
            url: config.url,
            statements: text,
            checksum: await Queue.checksum(text),
        });
    } else {
        await submit({[index]: list});
    }
};

/**
 * Message after an answer that was sent at once. An embedded H5P reports no points.
 *
 * @param {Object} answer
 * @returns {string}
 */
const savedText = (answer) => {
    if (config.mode === 'embedded') {
        return answer.stored ? textOf('status_saved') : '';
    }
    if (answer.status === 'hidden') {
        return textOf('result_hidden');
    }
    if (!answer.max) {
        return textOf('status_saved');
    }
    return textOf(answer.status === 'preview' ? 'result_preview' : 'attemptsaved', {raw: answer.raw, max: answer.max});
};

/**
 * React to the queue.
 *
 * @param {string} name
 * @param {Object} entry
 * @param {Object} detail Answer or error.
 */
const handleQueue = async(name, entry, detail) => {
    const own = entry.note && entry.note.token === config.token;
    if (name === 'sent') {
        showStatus('saved');
        if (own) {
            await Queue.dropState(stateId());
            if (config.single) {
                Lockdown.finish();
                showMessage('');
                showResult(detail);
            } else {
                showMessage(savedText(detail), 'success');
                setTimeout(() => showMessage(''), 6000);
            }
        }
        return;
    }
    if (name === 'login') {
        askForLogin();
        return;
    }
    if (name === 'waiting') {
        showStatus('offline');
        // An earlier request can block the way for the answers, so the entry does not have to be the own one.
        if (own || (finished && config.single)) {
            showMessage(textOf('waitingtosend'), 'warning');
        }
        return;
    }
    if (own) {
        showStatus('failed');
        showMessage(detail.message, 'danger');
    }
};

/**
 * Buttons of the player.
 */
const listenToButtons = () => {
    root.addEventListener('click', (event) => {
        const item = event.target.closest('[data-item]');
        const button = event.target.closest('[data-action]');
        if (item) {
            show(Number(item.dataset.item));
        }
        switch (button && button.dataset.action) {
            case 'icpro-previous':
                show(shown - 1);
                break;
            case 'icpro-next':
                show(shown + 1);
                break;
            case 'icpro-submit':
                ask();
                break;
            case 'icpro-confirm':
                handIn();
                break;
            case 'icpro-cancel':
                region('confirm').hidden = true;
                action('submit').hidden = false;
                action('submit').focus();
                break;
            case 'icpro-again':
                window.location.reload();
                break;
        }
    });
};

/**
 * Watch the connection and send what an earlier visit has left.
 */
const listenToNetwork = () => {
    let lost = 0;
    window.addEventListener('offline', () => {
        lost = Date.now();
        showStatus('offline');
    });
    window.addEventListener('online', async() => {
        if (config.mode === 'activity') {
            Telemetry.add('offlinesync', {duration: lost ? Math.round((Date.now() - lost) / 1000) : 0});
        }
        recordings.forEach((entry, key) => upload(key));
        await Queue.flush(config.userid);
        if (config.mode === 'activity') {
            saveServer();
        }
    });
    Queue.flush(config.userid);
};

/**
 * Start the player.
 */
export const init = async() => {
    const pending = new Pending('local_icpro/player:init');
    root = document.querySelector('[data-region="icpro-player"]');
    config = JSON.parse(region('config').textContent);
    window.H5PIntegration.saveFreq = false;
    window.H5PIntegration.reportingIsEnabled = false;
    await loadTexts();
    Queue.listen(handleQueue);
    if (config.mode === 'activity') {
        Telemetry.init(config);
    }
    if (config.remediate) {
        Remediation.init(Telemetry.add);
    }
    Frame.follow(root);
    listenToButtons();
    listenToNetwork();
    window.H5P.externalDispatcher.on('xAPI', function(event) {
        handleStatement(event, this).catch(window.console.error);
    });
    pending.resolve();
    await Lockdown.init(config.lockdown, (type, duration = 0) => Telemetry.add(type, {duration}));
    await restore();
    await show(0);
    region('loading').hidden = true;
    if (config.mode === 'activity') {
        if (config.offline) {
            repeat(saveLocal, SAVE_LOCAL);
        }
        repeat(saveServer, SAVE_SERVER);
        document.addEventListener('visibilitychange', () => document.hidden && !finished && saveServer());
        window.addEventListener('pagehide', () => config.offline && !finished && saveLocal());
    }
    // The other items follow one by one, so that a loss of the network later does no harm.
    await startAll();
};
