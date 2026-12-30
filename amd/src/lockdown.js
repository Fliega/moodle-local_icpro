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
 * Exam mode: full screen, no clipboard, and a log of what leaves the page.
 *
 * @module     local_icpro/lockdown
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {call} from 'local_icpro/queue';
import {get_string as getString} from 'core/str';

const STRICT = 2;
const SEB = 3;

let report = null;
let level = 0;
let started = false;
let finished = false;
let hiddenAt = 0;
let blurredAt = 0;

/**
 * Whether the browser can show the page in full screen.
 *
 * @returns {boolean}
 */
const canFullscreen = () => Boolean(document.fullscreenEnabled && document.documentElement.requestFullscreen);

/**
 * Whether full screen is asked for. Safe Exam Browser fills the screen itself.
 *
 * @returns {boolean}
 */
const wantsFullscreen = () => level === STRICT && canFullscreen();

/**
 * The outermost page, if it belongs to this site. In another system, such as with LTI, it cannot be read.
 *
 * @returns {Window}
 */
const topWindow = () => {
    try {
        return window.top.document ? window.top : window;
    } catch (error) {
        return window;
    }
};

/**
 * Refuse an action and note it.
 *
 * @param {Event} event
 */
const refuse = (event) => {
    if (finished) {
        return;
    }
    const type = event.type === 'cut' ? 'copy' : event.type;
    report(type);
    if (level >= STRICT) {
        event.preventDefault();
        event.stopPropagation();
    }
};

/**
 * Keys that print, save or show the source.
 *
 * @param {KeyboardEvent} event
 */
const checkKey = (event) => {
    if (finished || level < STRICT || !(event.ctrlKey || event.metaKey)) {
        return;
    }
    if (['p', 's', 'u'].includes(event.key.toLowerCase())) {
        event.preventDefault();
        report('print');
    }
};

/**
 * Another window came to the front, for example a second screen.
 */
const focusChanged = () => {
    if (finished || !started) {
        return;
    }
    // Moving between the page and its frames also takes the focus away for a moment.
    setTimeout(() => {
        const focused = topWindow().document.hasFocus();
        if (!focused && !blurredAt && !document.hidden) {
            blurredAt = Date.now();
        } else if (focused && blurredAt) {
            report('blur', Math.round((Date.now() - blurredAt) / 1000));
            blurredAt = 0;
        }
    }, 200);
};

/**
 * Watch a document. The content of an H5P often lives in a frame with a document of its own.
 *
 * @param {Document} target
 */
export const watch = (target) => {
    if (!level) {
        return;
    }
    ['copy', 'cut', 'paste', 'contextmenu'].forEach((name) => target.addEventListener(name, refuse, true));
    target.addEventListener('keydown', checkKey, true);
    target.defaultView.addEventListener('blur', focusChanged);
    target.defaultView.addEventListener('focus', focusChanged);
    if (level >= STRICT) {
        target.addEventListener('dragstart', (event) => {
            // Questions with parts to drag use the mouse, not this event, for their own parts.
            if (!event.target.closest || !event.target.closest('[draggable="true"]')) {
                event.preventDefault();
            }
        }, true);
        target.documentElement.classList.add('icpro-noselect');
    }
};

/**
 * The page was hidden or shown again.
 */
const visibilityChanged = () => {
    if (finished || !started) {
        return;
    }
    if (document.hidden) {
        hiddenAt = Date.now();
    } else if (hiddenAt) {
        report('tabhidden', Math.round((Date.now() - hiddenAt) / 1000));
        hiddenAt = 0;
        blurredAt = 0;
    }
};

/**
 * Full screen was left: cover the questions until it is back.
 */
const fullscreenChanged = async() => {
    if (finished || !started || !wantsFullscreen()) {
        return;
    }
    const overlay = document.querySelector('[data-region="icpro-overlay"]');
    if (document.fullscreenElement) {
        overlay.hidden = true;
        return;
    }
    report('fullscreenexit');
    overlay.querySelector('[data-region="icpro-overlay-title"]').textContent = await getString('fullscreenleft', 'local_icpro');
    overlay.querySelector('[data-region="icpro-overlay-text"]').textContent = await getString('fullscreenleft_text', 'local_icpro');
    overlay.querySelector('[data-action="icpro-start"]').textContent = await getString('fullscreenback', 'local_icpro');
    overlay.hidden = false;
    overlay.querySelector('[data-action="icpro-start"]').focus();
};

/**
 * Prepare the exam mode. Resolves when the learner has started.
 *
 * @param {number} value Level of the exam mode.
 * @param {Function} reporter Gets the name of an event and its duration in seconds.
 * @returns {Promise<void>}
 */
export const init = (value, reporter) => new Promise((resolve) => {
    level = value;
    report = reporter;
    if (!level) {
        resolve();
        return;
    }
    watch(document);
    document.addEventListener('visibilitychange', visibilityChanged);
    if (topWindow() !== window) {
        topWindow().addEventListener('blur', focusChanged);
        topWindow().addEventListener('focus', focusChanged);
    }
    document.addEventListener('fullscreenchange', fullscreenChanged);
    const overlay = document.querySelector('[data-region="icpro-overlay"]');
    if (!overlay || level === SEB) {
        if (overlay) {
            overlay.hidden = true;
        }
        started = true;
        report('started');
        resolve();
        return;
    }
    overlay.querySelector('[data-action="icpro-start"]').addEventListener('click', async() => {
        if (wantsFullscreen() && !document.fullscreenElement) {
            try {
                await document.documentElement.requestFullscreen();
            } catch (error) {
                report('nofullscreen');
            }
        } else if (!canFullscreen()) {
            report('nofullscreen');
        }
        overlay.hidden = true;
        if (!started) {
            started = true;
            report('started');
            resolve();
        }
    });
});

/**
 * The attempt is over: nothing is watched or blocked any more.
 */
export const finish = () => {
    finished = true;
    if (level && document.fullscreenElement) {
        document.exitFullscreen().catch(window.console.warn);
    }
};

/**
 * Ask Safe Exam Browser for its key and open the activity when it fits.
 *
 * @param {Object} config With cmid.
 */
export const checkBrowser = async(config) => {
    const security = window.SafeExamBrowser && window.SafeExamBrowser.security;
    if (!security) {
        return;
    }
    const verify = async() => {
        const url = window.location.href.split('#')[0];
        try {
            const answer = await call('local_icpro_verify_seb', {cmid: config.cmid, url, hash: security.configKey});
            if (answer.allowed) {
                window.location.reload();
            }
        } catch (error) {
            window.console.error(error);
        }
    };
    if (security.updateKeys) {
        security.updateKeys(verify);
    } else {
        verify();
    }
};
