<?php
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
 * Page of a live round for phones.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\live\session_manager;
use local_icpro\local\config;
use local_icpro\local\text;

$pin = preg_replace('/\D/', '', optional_param('pin', '', PARAM_TEXT));
$PAGE->set_url(new moodle_url('/local/icpro/join.php', $pin === '' ? [] : ['pin' => $pin]));
require_login(null, false);
if (isguestuser() || !config::site_enabled()) {
    throw new moodle_exception('error_disabled', 'local_icpro');
}
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('live_join', 'local_icpro'));
$problem = '';
$live = null;
if ($pin !== '') {
    // Six digits are quickly guessed, so wrong ones are counted.
    $cache = cache::make('local_icpro', 'live');
    $key = 'guess' . $USER->id;
    [$guesses, $since] = $cache->get($key) ?: [0, time()];
    [$guesses, $since] = time() - $since > MINSECS * 5 ? [0, time()] : [$guesses, $since];
    $live = $guesses < 20 ? session_manager::by_pin($pin) : null;
    if (!$live) {
        $cache->set($key, [$guesses + 1, $since]);
        $problem = get_string($guesses < 20 ? 'live_wrongpin' : 'live_toomany', 'local_icpro');
    }
}
if ($live) {
    [$course, $cm] = get_course_and_cm_from_cmid($live->cmid, 'h5pactivity');
    require_login($course, false, $cm);
    require_capability('local/icpro:joinlive', $cm->context);
    $nickname = text::plain(optional_param('nickname', '', PARAM_RAW), 100);
    if ($nickname !== '' && data_submitted()) {
        require_sesskey();
        session_manager::join($live, $USER->id, $nickname);
        redirect($PAGE->url);
    }
    $joined = session_manager::player_state($live, $USER->id)['joined'];
}
\local_icpro\local\navigation::bare($PAGE);
$PAGE->add_body_class('icpro-live-page');
if ($live && $joined) {
    $PAGE->requires->js_call_amd('local_icpro/live_classroom', 'play', [$live->id]);
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_icpro/live_join', [
    'action' => (new moodle_url('/local/icpro/join.php'))->out(false),
    'sesskey' => sesskey(),
    'pin' => $live ? $live->pin : '',
    'askpin' => !$live,
    'askname' => $live && !$joined,
    'playing' => $live && $joined,
    'name' => $USER->firstname,
    'problem' => $problem,
]);
echo $OUTPUT->footer();
