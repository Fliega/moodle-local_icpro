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
 * Video heatmap and replay of attempts.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\analytics\heatmap_engine;
use local_icpro\analytics\replay;
use local_icpro\local\navigation;

require_login();
$id = required_param('id', PARAM_INT);
$sessionid = optional_param('session', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$cm = navigation::module_page($id, 'analytics', $sessionid ? ['session' => $sessionid] : []);

if ($sessionid) {
    ['session' => $session, 'steps' => $steps, 'answers' => $answers] = replay::steps($cm, $sessionid);
    $person = core_user::get_user($session->userid, '*', MUST_EXIST);
    $last = end($steps);
    $PAGE->requires->js_call_amd('local_icpro/replay', 'init');
    echo $OUTPUT->header(), navigation::render_tabs('analytics');
    echo $OUTPUT->render_from_template('local_icpro/replay', [
        'name' => fullname($person),
        'started' => userdate($session->timecreated),
        'back' => (new moodle_url('/local/icpro/analytics.php', ['id' => $cm->id]))->out(false),
        'steps' => $steps,
        'hassteps' => (bool) $steps,
        'answers' => $answers,
        'hasanswers' => (bool) $answers,
        'last' => max(0, count($steps) - 1),
        'length' => heatmap_engine::clock($last ? (int) $last['at'] : 0),
    ]);
    echo $OUTPUT->footer();
    exit;
}

$parts = \local_icpro\local\remediation::parts($cm->id);
$videos = [];
foreach (heatmap_engine::all($cm) as $part => $map) {
    $videos[] = [
        'name' => $parts[$part] ?? $cm->get_formatted_name(['escape' => false]),
        'viewers' => $map['viewers'],
        'length' => heatmap_engine::clock($map['length']),
        'middle' => heatmap_engine::clock(intdiv($map['length'], 2)),
        'bars' => array_map(fn($bar) => ['time' => heatmap_engine::clock($bar['from']) . '-' . heatmap_engine::clock($bar['to'])]
            + $bar, $map['bars']),
    ];
}
[$rows, $total] = replay::sessions($cm, $page);
$sessions = [];
foreach ($rows as $row) {
    $sessions[] = [
        'name' => fullname($row),
        'started' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        'time' => $row->timesubmitted ? format_time(max(1, $row->timesubmitted - $row->timecreated)) : '',
        'incidents' => (int) $row->incidents,
        'url' => (new moodle_url('/local/icpro/analytics.php', ['id' => $cm->id, 'session' => $row->id]))->out(false),
    ];
}
$PAGE->requires->js_call_amd('local_icpro/heatmap_viewer', 'init');
echo $OUTPUT->header(), navigation::render_tabs('analytics');
groups_print_activity_menu($cm, $PAGE->url);
echo $OUTPUT->render_from_template('local_icpro/analytics', [
    'videos' => $videos,
    'hasvideos' => (bool) $videos,
    'sessions' => $sessions,
    'hassessions' => (bool) $sessions,
    'active' => \local_icpro\analytics\telemetry::is_active(\local_icpro\local\config::get($cm->id)),
]);
echo $OUTPUT->paging_bar($total, $page, replay::PERPAGE, $PAGE->url);
echo $OUTPUT->footer();
