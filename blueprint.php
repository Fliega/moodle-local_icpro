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
 * Links activities to a master item of the content bank.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\local\navigation;
use local_icpro\local\pool;
use local_icpro\local\text;
use local_icpro\studio\blueprints;

require_login();
$courseid = required_param('courseid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$course = navigation::course_page($courseid, 'blueprint');
$base = $PAGE->url;
$context = context_course::instance($course->id);
$masters = pool::available_items($context, 0);
$search = text::plain(optional_param('search', '', PARAM_RAW), 255);

if ($action !== '') {
    require_sesskey();
    $cmid = optional_param('cmid', 0, PARAM_INT);
    if ($action === 'link') {
        $contentid = required_param('master', PARAM_INT);
        if (!isset($masters[$contentid])) {
            throw new moodle_exception('error_item', 'local_icpro');
        }
        foreach (optional_param_array('activity', [], PARAM_INT) as $target) {
            if (blueprints::may_change($target)) {
                blueprints::link(
                    $contentid,
                    $target,
                    optional_param('autosync', 0, PARAM_BOOL),
                    optional_param('regrade', 0, PARAM_BOOL)
                );
            }
        }
    } else if (blueprints::may_change($cmid)) {
        $contentid = (int) $DB->get_field('local_icpro_blueprint', 'contentid', ['cmid' => $cmid], MUST_EXIST);
        if ($action === 'sync') {
            blueprints::queue($contentid, $cmid);
        } else if ($action === 'unlink') {
            blueprints::unlink($cmid);
        }
    }
    redirect($base, get_string('blueprint_queued', 'local_icpro'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$banks = array_map(fn($context) => $context->id, $context->get_parent_contexts(true));
$links = [];
foreach (blueprints::links($banks) as $row) {
    $links[] = [
        'master' => format_string($row->mastername, true, ['escape' => false]),
        'course' => format_string($row->coursename, true, ['escape' => false]),
        'activity' => format_string($row->activityname, true, ['escape' => false]),
        'url' => (new moodle_url('/mod/h5pactivity/view.php', ['id' => $row->cmid]))->out(false),
        'cmid' => $row->cmid,
        'waiting' => (int) $row->status === blueprints::WAITING,
        'synced' => $row->timesynced ? userdate($row->timesynced, get_string('strftimedatetimeshort', 'langconfig')) : '',
    ];
}
echo $OUTPUT->header(), navigation::render_tabs('blueprint');
echo $OUTPUT->render_from_template('local_icpro/blueprint', [
    'action' => $base->out(false),
    'courseid' => $course->id,
    'sesskey' => sesskey(),
    'search' => $search,
    'masters' => array_map(
        fn($id, $name) => ['value' => $id, 'name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8')],
        array_keys($masters),
        $masters
    ),
    'hasmasters' => (bool) $masters,
    'activities' => $activities = \local_icpro\studio\activity_search::for_blueprints($course, $search),
    'hasactivities' => (bool) $activities,
    'links' => $links,
    'haslinks' => (bool) $links,
]);
echo $OUTPUT->footer();
