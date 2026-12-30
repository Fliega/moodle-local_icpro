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
 * Finds and repairs barriers in the H5P of a course.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\local\navigation;
use local_icpro\local\package;
use local_icpro\studio\ai_client;
use local_icpro\studio\package_store;
use local_icpro\studio\wcag_fixer;

require_login();
$courseid = required_param('courseid', PARAM_INT);
$key = optional_param('package', '', PARAM_ALPHANUM);
$action = optional_param('action', '', PARAM_ALPHA);
$course = navigation::course_page($courseid, 'access', $key === '' ? [] : ['package' => $key]);
$base = new moodle_url('/local/icpro/access.php', ['courseid' => $course->id]);
$packages = package_store::all($course);
$canask = ai_client::is_enabled() && has_capability('local/icpro:useai', context_course::instance($course->id));
$drafts = ['alts' => [], 'captions' => []];
$notes = [];

if ($key !== '' && !isset($packages[$key])) {
    throw new moodle_exception('error_item', 'local_icpro');
}
if ($action !== '' && $key !== '') {
    require_sesskey();
    try {
        if ($action === 'repair') {
            $done = wcag_fixer::repair(
                $key,
                optional_param_array('alt', [], PARAM_TEXT),
                optional_param_array('captions', [], PARAM_RAW),
                optional_param('contrast', 0, PARAM_BOOL),
                substr(current_language(), 0, 2)
            );
            redirect(new moodle_url($base, ['package' => $key]), get_string('access_done', 'local_icpro', $done));
        } else if ($action === 'suggest' && $canask) {
            core_php_time_limit::raise(600);
            \core\session\manager::write_close();
            $drafts = wcag_fixer::suggest($key);
        }
    } catch (moodle_exception $e) {
        $notes[] = $e->getMessage();
    }
}
$check = function (string $key) use (&$notes, $packages): ?array {
    try {
        $file = package_store::file($key);
        $content = $file ? package::read($file) : null;
        return $content ? wcag_fixer::check($content->params, $content->library) : null;
    } catch (moodle_exception $e) {
        $notes[] = html_entity_decode($packages[$key]->name, ENT_QUOTES, 'UTF-8') . ': ' . $e->getMessage();
        return null;
    }
};
$data = ['action' => $base->out(false), 'sesskey' => sesskey(), 'package' => $key,
    'canask' => $canask, 'host' => ai_client::host()];
if ($key !== '') {
    $problems = $check($key) ?? [];
    $data['one'] = [
        'name' => html_entity_decode($packages[$key]->name, ENT_QUOTES, 'UTF-8'),
        'none' => !$problems,
        'alts' => [],
        'captions' => [],
        'contrast' => count(array_filter($problems, fn($problem) => $problem->kind === 'contrast')),
    ];
    foreach ($problems as $problem) {
        if ($problem->kind !== 'contrast') {
            $name = $problem->kind === 'alt' ? 'alts' : 'captions';
            $data['one'][$name][] = ['id' => $problem->id, 'text' => $problem->text, 'file' => basename($problem->path),
                'draft' => $drafts[$name][$problem->id] ?? ''];
        }
    }
} else {
    foreach ($packages as $row) {
        $problems = $check($row->key);
        if ($problems === null) {
            continue;
        }
        $counts = array_count_values(array_column($problems, 'kind'));
        $data['list'][] = ['name' => html_entity_decode($row->name, ENT_QUOTES, 'UTF-8'), 'alt' => $counts['alt'] ?? 0,
            'contrast' => $counts['contrast'] ?? 0, 'captions' => $counts['captions'] ?? 0, 'good' => !$problems,
            'url' => (new moodle_url($base, ['package' => $row->key]))->out(false)];
    }
    $data['haslist'] = !empty($data['list']);
}
echo $OUTPUT->header(), navigation::render_tabs('access');
foreach ($notes as $note) {
    echo $OUTPUT->notification(s($note), \core\output\notification::NOTIFY_WARNING);
}
echo $OUTPUT->render_from_template('local_icpro/access', $data);
echo $OUTPUT->footer();
