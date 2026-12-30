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
 * Collects what happens in an H5P: xAPI events, use of videos, clicks and changed answers.
 *
 * @module     local_icpro/telemetry
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {send} from 'local_icpro/queue';

const FLUSH = 15000;
const MOST = 100;
const SAMPLE = 500;
const VERBS = ['interacted', 'answered', 'completed', 'progressed'];
const STATES = ['ended', 'played', 'paused'];

let settings = null;
let events = [];
let timer = null;
const leaving = [];

/**
 * Send the collected events.
 *
 * @returns {Promise<void>}
 */
export const flush = async() => {
    clearTimeout(timer);
    timer = null;
    if (!events.length || !settings) {
        return;
    }
    const list = events;
    events = [];
    await send(settings.userid, 'local_icpro_record_events', {cmid: settings.cmid, token: settings.token, events: list});
};

/**
 * Send the collected events while the page goes away. An ordinary request would be cut off.
 */
const flushAtEnd = () => {
    if (!events.length) {
        return;
    }
    const now = Date.now();
    const list = events.map((event) => ({...event, age: Math.round((now - event.at) / 1000)}));
    const methodname = 'local_icpro_record_events';
    const args = {cmid: settings.cmid, token: settings.token, events: JSON.stringify(list), checksum: ''};
    const body = new Blob([JSON.stringify([{index: 0, methodname, args}])], {type: 'application/json'});
    const url = `${M.cfg.wwwroot}/lib/ajax/service.php?sesskey=${M.cfg.sesskey}&info=${methodname}`;
    if (navigator.onLine && navigator.sendBeacon(url, body)) {
        events = [];
    } else {
        // The outbox keeps them for the next visit.
        flush();
    }
};

/**
 * Note an event.
 *
 * @param {string} type
 * @param {Object} [details] With subcontent, time, response, raw, max or duration.
 */
export const add = (type, details = {}) => {
    if (!settings) {
        return;
    }
    events.push({type, at: Date.now(), ...details});
    if (events.length >= MOST) {
        flush();
    } else if (!timer) {
        timer = setTimeout(flush, FLUSH);
    }
};

/**
 * Id of the part a statement speaks about.
 *
 * @param {Object} statement
 * @returns {string}
 */
export const partOf = (statement) => {
    const match = /[?&]subContentId=([\w-]+)/.exec((statement.object && statement.object.id) || '');
    return match ? match[1] : '';
};

/**
 * Note an xAPI statement.
 *
 * @param {Object} statement
 */
export const addStatement = (statement) => {
    const verb = ((statement.verb && statement.verb.id) || '').split('/').pop();
    // An answered question can open another activity, so the server hears of it in any case.
    const counts = verb === 'answered' && !settings.single;
    if (!VERBS.includes(verb) || !(settings.telemetry || counts)) {
        return;
    }
    const result = statement.result || {};
    const extensions = (statement.object.definition && statement.object.definition.extensions) || {};
    const place = extensions['http://id.tincanapi.com/extension/ending-point'];
    add(verb, {
        subcontent: partOf(statement) || undefined,
        response: place !== undefined && verb === 'progressed' ? String(place) : result.response,
        raw: result.score && result.score.raw,
        max: result.score && result.score.max,
    });
    if (counts) {
        flush();
    }
};

/**
 * Listen to a video: when it plays, stops and jumps, and which seconds were seen.
 *
 * @param {Object} video Instance of H5P.Video.
 * @param {string} id Id of the content the video belongs to.
 */
const watchVideo = (video, id) => {
    const seen = new Set();
    let last = null;
    let reported = 0;
    let playing = false;
    const position = () => Number(video.getCurrentTime && video.getCurrentTime()) || 0;
    const reportSeen = () => {
        const length = Math.floor(Number(video.getDuration && video.getDuration()) || 0);
        if (seen.size > reported && length) {
            reported = seen.size;
            add('watched', {subcontent: id || undefined, time: Math.min(length, seen.size), max: length});
        }
    };
    video.on('stateChange', (event) => {
        const state = STATES[event.data];
        if (!state) {
            return;
        }
        playing = state === 'played';
        if (settings.telemetry) {
            add(state, {subcontent: id || undefined, time: Math.floor(position())});
        }
        if (!playing) {
            // The next page may open with it.
            reportSeen();
            flush();
        }
    });
    leaving.push((gone) => {
        if (gone && playing && settings.telemetry) {
            add('paused', {subcontent: id || undefined, time: Math.floor(position())});
        }
        reportSeen();
    });
    let ticks = 0;
    setInterval(() => {
        const now = position();
        if (last !== null && Math.abs(now - last) > 2 && settings.telemetry) {
            add('seeked', {subcontent: id || undefined, time: Math.floor(now), response: String(Math.floor(last))});
        }
        if (playing && (last === null || Math.abs(now - last) <= 2)) {
            seen.add(Math.floor(now));
        }
        last = now;
        ticks++;
        if (ticks % 20 === 0) {
            reportSeen();
        }
    }, SAMPLE);
};

/**
 * Words on an element, for the replay of an attempt.
 *
 * @param {Element} element
 * @returns {string}
 */
const labelOf = (element) => {
    const text = element.getAttribute('aria-label') || element.innerText || element.title || '';
    return text.replace(/\s+/g, ' ').trim().slice(0, 100);
};

/**
 * Note clicks and changed fields in the document of an H5P.
 *
 * @param {Document} target
 */
const watchDocument = (target) => {
    target.addEventListener('click', (event) => {
        const element = event.target.closest('button, a, input, li, label, [role="button"], [role="radio"], [role="checkbox"], '
            + '[role="option"], [role="tab"], [role="menuitem"], [role="slider"]');
        const label = element ? labelOf(element) : '';
        if (label) {
            add('clicked', {response: label});
        }
    }, true);
    target.addEventListener('change', (event) => {
        const element = event.target;
        if (!element.matches('input:not([type="radio"]):not([type="checkbox"]), textarea, select')) {
            return;
        }
        const label = labelOf(element);
        add('interacted', {response: (label ? label + ': ' : '') + element.value.slice(0, 1000)});
    }, true);
};

/**
 * Begin to collect.
 *
 * @param {Object} config With cmid, token, userid and telemetry.
 */
export const init = (config) => {
    settings = config;
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            leaving.forEach((report) => report(false));
            flushAtEnd();
        }
    });
    window.addEventListener('pagehide', () => {
        leaving.forEach((report) => report(true));
        flushAtEnd();
    });
    if (settings.telemetry) {
        add('opened');
    }
};

/**
 * Attach to one H5P that has started.
 *
 * @param {Window} frame Window the H5P runs in.
 */
export const attach = (frame) => {
    if (!settings) {
        return;
    }
    if (settings.telemetry) {
        watchDocument(frame.document);
    }
    const parts = frame.H5P.icpro || [];
    parts.filter((part) => part.name === 'H5P.Video').forEach((part) => {
        // A video inside of an interactive video has no id: the milestone belongs to the content around it.
        const owner = parts.find((other) => other.instance.video === part.instance);
        watchVideo(part.instance, owner ? owner.id : part.id);
    });
};
