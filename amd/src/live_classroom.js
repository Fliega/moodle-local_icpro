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
 * Live round: the screen in the room and the phones. Both ask for news every 1.5 seconds.
 *
 * @module     local_icpro/live_classroom
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString} from 'core/str';

const PAUSE = 1500;
const LONGEST = 12000;
const TIMEOUT = 8000;
const NAMES = ['lobby', 'question', 'reveal', 'podium', 'ended'];

/**
 * Call a web service. The page itself deals with problems.
 *
 * @param {string} methodname
 * @param {Object} args
 * @returns {Promise<Object>}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}], true, true, false, TIMEOUT)[0]);

/**
 * Ask again and again. After a problem the breaks get longer, and they differ a little, so that a room does not ask at once.
 *
 * @param {Object} args
 * @param {Element} problem Element with the notice about the connection.
 * @param {Function} show Gets the state.
 * @returns {Function} Asks at once.
 */
const poll = (args, problem, show) => {
    let timer = null;
    let failures = 0;
    let round = 0;
    const ask = async() => {
        clearTimeout(timer);
        round++;
        const own = round;
        let state = null;
        try {
            state = await call('local_icpro_live_state', args);
            failures = 0;
        } catch (error) {
            failures++;
        }
        // A newer question is on its way: its answer counts.
        if (own !== round) {
            return;
        }
        problem.hidden = failures < 2;
        if (state) {
            await show(state);
        }
        if (!state || NAMES[state.state] !== 'ended') {
            timer = setTimeout(ask, Math.min(LONGEST, PAUSE * 2 ** Math.min(failures, 4)) * (0.9 + Math.random() / 5));
        }
    };
    ask();
    return ask;
};

/**
 * Element with a text.
 *
 * @param {string} tag
 * @param {string} className
 * @param {string} text
 * @returns {Element}
 */
const make = (tag, className, text = '') => {
    const element = document.createElement(tag);
    element.className = className;
    element.textContent = text;
    return element;
};

/**
 * Sign of an option, so that nobody has to tell the colours apart.
 *
 * @param {number} index
 * @returns {string}
 */
const letter = (index) => String.fromCharCode(65 + index);

/**
 * Screen in the room.
 *
 * @param {number} liveid
 * @param {string} back Address after the end.
 */
export const host = (liveid, back) => {
    const root = document.querySelector('[data-region="icpro-live"]');
    const region = (name) => root.querySelector(`[data-region="${name}"]`);
    const next = root.querySelector('[data-action="next"]');
    let shown = '';
    let deadline = 0;
    let total = 1;
    let action = 'next';
    let revealed = '';

    const control = async(name, playerid = 0, byitself = false) => {
        let done = false;
        next.disabled = true;
        try {
            await call('local_icpro_live_control', {liveid, action: name, playerid});
            done = true;
            await refresh();
        } catch (error) {
            if (byitself) {
                region('problem').hidden = false;
            } else {
                Notification.exception(error);
            }
        }
        next.disabled = false;
        return done;
    };

    const names = async(ranking) => {
        const list = region('names');
        const known = new Set(ranking.map((player) => String(player.id)));
        [...list.children].filter((item) => !known.has(item.dataset.id)).forEach((item) => item.remove());
        const label = await getString('live_remove', 'local_icpro');
        ranking.filter((player) => !list.querySelector(`[data-id="${player.id}"]`)).forEach((player) => {
            const item = make('li', 'icpro-live-name', player.name);
            item.dataset.id = player.id;
            const button = make('button', 'icpro-live-remove', '\u00d7');
            button.type = 'button';
            button.setAttribute('aria-label', `${label}: ${player.name}`);
            button.addEventListener('click', () => control('remove', player.id));
            item.append(button);
            list.append(item);
        });
    };

    const ranks = (list, players) => list.replaceChildren(...players.map((player) => {
        const item = make('li', 'icpro-live-rank');
        item.append(make('span', '', player.name), make('strong', '', String(player.score)));
        return item;
    }));

    const question = async(state) => {
        region('number').textContent = await getString('live_number', 'local_icpro',
            {number: state.position + 1, count: state.count});
        region('text').textContent = state.text;
        region('options').replaceChildren(...state.options.map((text, index) => {
            const item = make('li', `icpro-live-option icpro-tone-${index}`);
            item.append(make('span', 'icpro-live-letter', letter(index)), make('span', 'icpro-live-label', text));
            return item;
        }));
        region('ranking').hidden = true;
    };

    const reveal = (state) => {
        const most = Math.max(1, ...state.votes);
        [...region('options').children].forEach((item, index) => {
            item.classList.toggle('icpro-right', state.correct.includes(index));
            item.classList.toggle('icpro-wrong', !state.correct.includes(index));
            const votes = make('span', 'icpro-live-votes', String(state.votes[index]));
            votes.style.setProperty('--icpro-share', Math.round(100 * state.votes[index] / most));
            item.append(votes);
        });
        ranks(region('ranking'), state.ranking);
        region('ranking').hidden = !state.ranking.length;
    };

    const podium = (state) => {
        ranks(region('podium'), state.ranking.slice(0, 3));
        ranks(region('rest'), state.ranking.slice(3));
    };

    const show = async(state) => {
        const name = NAMES[state.state];
        if (name === 'ended') {
            window.location.href = back;
            return;
        }
        if (name === 'question') {
            // Before anything that waits for the network: the clock would end the question with the time of the last one.
            const complete = state.players && state.answered >= state.players;
            deadline = complete ? 0 : Date.now() + 1000 * state.left;
            total = state.seconds;
        }
        const key = `${name}-${state.position}`;
        if (name === 'lobby') {
            await names(state.ranking);
        }
        if (key !== shown) {
            shown = key;
            root.dataset.state = name;
            root.querySelectorAll('[data-part]').forEach((part) => {
                part.hidden = part.dataset.part !== (name === 'reveal' ? 'question' : name);
            });
            if (name === 'question' || name === 'reveal') {
                await question(state);
            }
            if (name === 'reveal') {
                reveal(state);
            } else if (name === 'podium') {
                podium(state);
            }
            action = name === 'question' ? 'reveal' : 'next';
            const labels = {lobby: 'live_begin', question: 'live_reveal', reveal: 'live_next'};
            next.hidden = name === 'podium';
            if (labels[name]) {
                next.textContent = await getString(labels[name], 'local_icpro');
            }
        }
        region('count').textContent = await getString(name === 'question' ? 'live_answered' : 'live_playercount', 'local_icpro',
            {answered: state.answered, players: state.players});
    };

    const refresh = poll({liveid, host: true}, region('problem'), show);

    setInterval(() => {
        if (root.dataset.state !== 'question') {
            return;
        }
        const left = Math.max(0, deadline - Date.now()) / 1000;
        region('left').textContent = String(Math.ceil(left));
        region('bar').style.width = `${Math.min(100, 100 * left / total)}%`;
        // One request for each question, also when the answer takes a while, and another one after a failure.
        if (!left && revealed !== shown) {
            const place = shown;
            revealed = place;
            control('reveal', 0, true).then((done) => done || setTimeout(() => {
                revealed = revealed === place ? '' : revealed;
            }, PAUSE)).catch(Notification.exception);
        }
    }, 200);

    next.addEventListener('click', () => control(action));
    root.querySelector('[data-action="end"]').addEventListener('click', () => control('end'));
};

/**
 * Phone of a player.
 *
 * @param {number} liveid
 */
export const play = (liveid) => {
    const root = document.querySelector('[data-region="icpro-phone"]');
    const region = (name) => root.querySelector(`[data-region="${name}"]`);
    const send = root.querySelector('[data-action="send"]');
    let position = -1;
    let shown = '';
    let sent = -1;

    const message = async(key, data, tone = '') => {
        region('answering').hidden = true;
        region('message').hidden = false;
        region('message').dataset.tone = tone;
        region('message').textContent = await getString(key, 'local_icpro', data);
    };

    const chosen = () => [...region('options').querySelectorAll('[aria-pressed="true"]')].map((button) => button.dataset.index);

    const answer = async() => {
        const list = chosen();
        if (!list.length || sent === position) {
            return;
        }
        sent = position;
        try {
            const result = await call('local_icpro_live_answer', {liveid, position, chosen: list.join(',')});
            await message(result.accepted ? 'live_sent' : 'live_late');
        } catch (error) {
            // The person can try again.
            sent = -1;
            region('problem').hidden = false;
        }
    };

    const question = (state) => {
        position = state.position;
        region('text').textContent = state.text;
        region('options').replaceChildren(...state.options.map((text, index) => {
            const button = make('button', `icpro-phone-option icpro-tone-${index}`);
            button.type = 'button';
            button.dataset.index = index;
            button.setAttribute('aria-pressed', 'false');
            button.append(make('span', 'icpro-live-letter', letter(index)), make('span', '', text));
            button.addEventListener('click', () => {
                if (sent === position) {
                    return;
                }
                if (state.single) {
                    // After a failed request a choice is still marked. Only the button of this tap counts.
                    [...region('options').children].forEach((other) => {
                        other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                    });
                    answer();
                    return;
                }
                button.setAttribute('aria-pressed', button.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
                send.hidden = !chosen().length;
            });
            return button;
        }));
        send.hidden = true;
        region('message').hidden = true;
        region('answering').hidden = false;
    };

    const show = async(state) => {
        const name = NAMES[state.state];
        if (!state.joined) {
            window.location.reload();
            return;
        }
        const key = `${name}-${state.position}-${state.answered}`;
        if (key === shown) {
            return;
        }
        shown = key;
        if (name === 'question') {
            if (state.answered) {
                await message('live_sent');
            } else if (sent !== state.position) {
                question(state);
            }
        } else if (name === 'reveal') {
            await message(state.points ? 'live_right' : 'live_wrong', state, state.points ? 'right' : 'wrong');
        } else if (name === 'lobby') {
            await message('live_wait');
        } else {
            await message('live_final', state);
        }
    };

    send.addEventListener('click', answer);
    poll({liveid, host: false}, region('problem'), show);
};
