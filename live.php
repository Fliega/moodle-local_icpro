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
 * Screen of a live round, for the room.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\live\session_manager;
use local_icpro\local\navigation;

require_login();
$id = required_param('id', PARAM_INT);
$liveid = optional_param('live', 0, PARAM_INT);
$cm = navigation::module_page($id, 'live', $liveid ? ['live' => $liveid] : []);
$base = new moodle_url('/local/icpro/live.php', ['id' => $cm->id]);

if (optional_param('start', 0, PARAM_BOOL)) {
    require_sesskey();
    $live = session_manager::create($cm, optional_param('seconds', 20, PARAM_INT));
    redirect(new moodle_url($base, ['live' => $live->id]));
}
if ($liveid) {
    $live = session_manager::get($liveid);
    if ($live->cmid !== (int) $cm->id || $live->hostid !== (int) $USER->id) {
        throw new moodle_exception('error_livehost', 'local_icpro');
    }
    if ($live->state === session_manager::ENDED) {
        redirect($base);
    }
    \local_icpro\local\navigation::bare($PAGE);
    $PAGE->add_body_class('icpro-live-page');
    $join = new moodle_url('/local/icpro/join.php', ['pin' => $live->pin]);
    $code = new core_qrcode($join->out(false));
    $PAGE->requires->js_call_amd('local_icpro/live_classroom', 'host', [$live->id, $base->out(false)]);
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('local_icpro/live_host', [
        'title' => $cm->get_formatted_name(['escape' => false]),
        'pin' => substr($live->pin, 0, 3) . ' ' . substr($live->pin, 3),
        'address' => preg_replace('~^https?://~', '', (new moodle_url('/local/icpro/join.php'))->out(false)),
        'code' => 'data:image/png;base64,' . base64_encode($code->getBarcodePngData(8, 8)),
    ]);
    echo $OUTPUT->footer();
    exit;
}
$file = \local_icpro\local\package::of_activity($cm->id);
$content = $file ? \local_icpro\local\package::read($file) : null;
$count = $content ? count(\local_icpro\live\question_source::find($content->params, $content->library)) : 0;
echo $OUTPUT->header(), navigation::render_tabs('live');
echo $OUTPUT->render_from_template('local_icpro/live_start', [
    'action' => $base->out(false),
    'sesskey' => sesskey(),
    'count' => $count,
    'times' => array_map(fn($seconds) => ['seconds' => $seconds, 'selected' => $seconds === 20], [10, 20, 30, 45, 60, 90, 120]),
]);
echo $OUTPUT->footer();
