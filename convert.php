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
 * Converts between the question bank and H5P, and prints an H5P.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once($CFG->libdir . '/questionlib.php');

use local_icpro\local\navigation;
use local_icpro\studio\h5p_factory;
use local_icpro\studio\package_store;
use local_icpro\studio\pdf_exporter;
use local_icpro\studio\qbank_converter;

require_login();
$courseid = required_param('courseid', PARAM_INT);
$categoryid = optional_param('category', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$course = navigation::course_page($courseid, 'convert', $categoryid ? ['category' => $categoryid] : []);
$context = context_course::instance($course->id);
$base = new moodle_url('/local/icpro/convert.php', ['courseid' => $course->id]);
$packages = package_store::all($course);
$sources = qbank_converter::categories($course, 'moodle/question:useall');
$targets = qbank_converter::categories($course, 'moodle/question:add');
$problem = '';

if ($action !== '') {
    require_sesskey();
    $key = optional_param('package', '', PARAM_ALPHANUM);
    $title = optional_param('title', '', PARAM_TEXT);
    try {
        if (in_array($action, ['print', 'bank', 'quiz'], true) && !isset($packages[$key])) {
            throw new moodle_exception('error_item', 'local_icpro');
        }
        if ($action === 'print') {
            $answers = optional_param('answers', 0, PARAM_BOOL);
            $variant = min(9999, max(1, optional_param('variant', 1, PARAM_INT)));
            $name = html_entity_decode($packages[$key]->name, ENT_QUOTES, 'UTF-8');
            $pdf = pdf_exporter::create(package_store::file($key), $name, $answers, $variant);
            send_file(
                $pdf,
                clean_filename($name . ($answers ? '-key' : '') . '-' . $variant) . '.pdf',
                0,
                0,
                true,
                true,
                'application/pdf'
            );
        } else if ($action === 'package') {
            require_capability('moodle/contentbank:upload', $context);
            if (!isset($sources[$categoryid])) {
                throw new moodle_exception('error_item', 'local_icpro');
            }
            $ids = array_intersect(
                optional_param_array('question', [], PARAM_INT),
                array_keys(qbank_converter::questions($categoryid))
            );
            [$path, $left] = qbank_converter::to_h5p($ids, $title, optional_param('slides', 0, PARAM_BOOL));
            $content = h5p_factory::to_content_bank($context, $path, $title, $USER->id);
            $text = $left ? get_string('convert_left', 'local_icpro', s(implode(', ', $left)))
                : get_string('convert_done', 'local_icpro');
            redirect(new moodle_url('/contentbank/view.php', ['id' => $content->get_id()]), $text);
        } else if ($action === 'bank' || $action === 'quiz') {
            if ($action === 'quiz') {
                $name = html_entity_decode($packages[$key]->name, ENT_QUOTES, 'UTF-8');
                [$cmid, $ids, $left] = qbank_converter::to_quiz(package_store::file($key), $course, $name);
                $url = new moodle_url('/mod/quiz/edit.php', ['cmid' => $cmid]);
            } else {
                $target = optional_param('target', 0, PARAM_INT);
                if (!isset($targets[$target])) {
                    throw new moodle_exception('error_item', 'local_icpro');
                }
                [$ids, $left] = qbank_converter::to_question_bank(package_store::file($key), $target, $course);
                $url = $base;
            }
            $text = get_string('convert_imported', 'local_icpro', count($ids))
                . ($left ? ' ' . get_string('convert_left', 'local_icpro', s(implode(', ', $left))) : '');
            redirect($url, $text, null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (moodle_exception $e) {
        $problem = $e->getMessage();
    }
}
$menu = fn(array $options, $current = null): array => array_map(
    fn($value, $name) => ['value' => $value, 'name' => $name, 'selected' => $value == $current],
    array_keys($options),
    $options
);
$questions = isset($sources[$categoryid]) ? qbank_converter::questions($categoryid) : [];
$PAGE->requires->js_call_amd('local_icpro/check_all', 'init');
echo $OUTPUT->header(), navigation::render_tabs('convert');
if ($problem !== '') {
    echo $OUTPUT->notification(s($problem), \core\output\notification::NOTIFY_ERROR);
}
echo $OUTPUT->render_from_template('local_icpro/convert', [
    'action' => $base->out(false),
    'courseid' => $course->id,
    'sesskey' => sesskey(),
    'packages' => $menu(array_map(fn($package) => html_entity_decode($package->name, ENT_QUOTES, 'UTF-8'), $packages)),
    'haspackages' => (bool) $packages,
    'sources' => $menu(array_map(fn($name) => html_entity_decode($name, ENT_QUOTES, 'UTF-8'), $sources), $categoryid),
    'hassources' => $sources && has_capability('moodle/contentbank:upload', $context),
    'targets' => $menu(array_map(fn($name) => html_entity_decode($name, ENT_QUOTES, 'UTF-8'), $targets)),
    'hastargets' => (bool) $targets,
    'canquiz' => has_capability('mod/quiz:addinstance', $context),
    'category' => $categoryid,
    'questions' => $menu($questions),
    'hasquestions' => (bool) $questions,
    'emptycategory' => $categoryid && !$questions,
]);
echo $OUTPUT->footer();
