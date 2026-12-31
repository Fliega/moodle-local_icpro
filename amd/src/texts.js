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
 * Texts of the player. All are loaded at the start, because without a connection it would be too late for them.
 *
 * @module     local_icpro/texts
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import {get_strings as getStrings} from 'core/str';

/** Names of the values in each text; "a" stands for a single value. */
const VALUES = {
    'attemptsaved': ['raw', 'max'],
    'attemptsleft': ['a'],
    'error_session': [],
    'error_start': [],
    'fullscreenback': [],
    'fullscreenleft': [],
    'fullscreenleft_text': [],
    'handin_open': ['a'],
    'handin_recording': [],
    'handin_sure': [],
    'itemof': ['number', 'count'],
    'loginended': [],
    'recordingfailed': ['a'],
    'recordinglogin': [],
    'recordingsaved': [],
    'recordingwaits': [],
    'result_hidden': [],
    'result_open': [],
    'result_points': ['raw', 'max'],
    'result_preview': ['raw', 'max'],
    'result_waiting': ['raw', 'max', 'open'],
    'status_failed': [],
    'status_login': [],
    'status_offline': [],
    'status_saved': [],
    'waitingtosend': [],
};

const texts = new Map();

/**
 * Load all texts, with marks in the place of the values.
 *
 * @returns {Promise<void>}
 */
export const load = async() => {
    const keys = Object.keys(VALUES);
    const list = await getStrings(keys.map((key) => {
        const names = VALUES[key];
        const param = names[0] === 'a' ? '%a%' : Object.fromEntries(names.map((name) => [name, `%${name}%`]));
        return {key, component: 'local_icpro', param: names.length ? param : undefined};
    }));
    keys.forEach((key, index) => texts.set(key, list[index]));
};

/**
 * A text with its values.
 *
 * @param {string} key
 * @param {Object|string|number} [values]
 * @returns {string}
 */
export const text = (key, values = {}) => VALUES[key].reduce(
    (result, name) => result.replace(`%${name}%`, () => String(name === 'a' ? values : values[name])),
    texts.get(key) || ''
);
