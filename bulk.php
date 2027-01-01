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
 * Changes H5P activities of the whole site at once.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_icpro\local\config;
use local_icpro\local\text;
use local_icpro\studio\activity_search;

admin_externalpage_setup('local_icpro_bulk');
require_capability('local/icpro:bulkmanage', context_system::instance());
$search = text::plain(optional_param('search', '', PARAM_RAW), 255);
$categoryid = optional_param('category', 0, PARAM_INT);
$url = new moodle_url('/local/icpro/bulk.php', ['search' => $search, 'category' => $categoryid]);

if (optional_param('apply', 0, PARAM_BOOL)) {
    require_sesskey();
    $changes = [];
    foreach (['retrymode', 'solutionmode', 'brand'] as $name) {
        $value = optional_param($name, -1, PARAM_INT);
        if ($value >= 0) {
            $changes[$name] = $value;
        }
    }
    $display = [];
    foreach (['export', 'embed', 'copyright'] as $name) {
        $value = optional_param($name, -1, PARAM_INT);
        if ($value >= 0) {
            $display[$name] = (bool) $value;
        }
    }
    $ids = array_intersect(
        optional_param_array('activity', [], PARAM_INT),
        array_keys(activity_search::find($search, $categoryid))
    );
    $count = $changes || $display ? \local_icpro\studio\bulk_manager::apply($ids, $changes, $display) : 0;
    redirect($url, get_string('bulk_done', 'local_icpro', $count), null, \core\output\notification::NOTIFY_SUCCESS);
}
$activities = [];
foreach (activity_search::find($search, $categoryid) as $row) {
    $activities[] = ['value' => $row->cmid, 'name' => activity_search::name($row)];
}
$options = fn(string $name, array $choices): array => ['name' => $name, 'label' => get_string('bulk_' . $name, 'local_icpro'),
    'choices' => array_map(
        fn($value, $key) => ['value' => $value, 'text' => get_string($key, 'local_icpro')],
        array_keys($choices),
        $choices
    )];
$modes = [config::KEEP => 'mode_keep', config::FORCE_ON => 'mode_on', config::FORCE_OFF => 'mode_off'];
$switch = [1 => 'bulk_on', 0 => 'bulk_off'];
$categories = [];
foreach (core_course_category::make_categories_list() as $value => $name) {
    $categories[] = ['value' => $value, 'name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8'),
        'selected' => $value == $categoryid];
}
$PAGE->requires->js_call_amd('local_icpro/check_all', 'init');
echo $OUTPUT->header(), $OUTPUT->heading(get_string('bulk', 'local_icpro'));
echo $OUTPUT->render_from_template('local_icpro/bulk', [
    'action' => (new moodle_url('/local/icpro/bulk.php'))->out(false),
    'sesskey' => sesskey(),
    'search' => $search,
    'category' => $categoryid,
    'categories' => $categories,
    'activities' => $activities,
    'hasactivities' => (bool) $activities,
    'full' => count($activities) >= activity_search::LIMIT ? activity_search::LIMIT : 0,
    'fields' => [
        $options('retrymode', $modes), $options('solutionmode', $modes), $options('brand', $switch),
        $options('export', $switch), $options('embed', $switch), $options('copyright', $switch),
    ],
]);
echo $OUTPUT->footer();
