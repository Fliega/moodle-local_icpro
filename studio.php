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
 * Creates H5P drafts from learning material.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\local\navigation;
use local_icpro\studio\ai_builder;
use local_icpro\studio\ai_client;
use local_icpro\studio\material;

require_login();
$courseid = required_param('courseid', PARAM_INT);
$course = navigation::course_page($courseid, 'studio');
$context = context_course::instance($course->id);
require_capability('moodle/contentbank:upload', $context);
if (!ai_client::is_enabled()) {
    throw new moodle_exception('error_aidisabled', 'local_icpro');
}
$form = new \local_icpro\form\studio($PAGE->url);
$form->set_data(['courseid' => $course->id]);
$problem = '';
if ($data = $form->get_data()) {
    try {
        $text = match ($data->source) {
            'file' => material::from_file($form->file()),
            'url' => material::from_url($data->url),
            default => core_text::substr($data->text, 0, material::MAXLENGTH),
        };
        $languages = get_string_manager()->get_list_of_translations();
        ai_builder::queue($context, (object) ['title' => $data->title, 'material' => $text, 'questions' => $data->questions,
            'cards' => $data->cards, 'language' => $languages[$data->language] ?? '']);
        redirect($PAGE->url, get_string('studio_queued', 'local_icpro'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        $problem = $e->getMessage();
    }
}
echo $OUTPUT->header(), navigation::render_tabs('studio');
if ($problem !== '') {
    echo $OUTPUT->notification(s($problem), \core\output\notification::NOTIFY_ERROR);
}
echo $OUTPUT->render_from_template('local_icpro/studio', [
    'host' => ai_client::host(),
    'waiting' => ai_builder::waiting(),
    'bankurl' => (new moodle_url('/contentbank/index.php', ['contextid' => $context->id]))->out(false),
]);
$form->display();
echo $OUTPUT->footer();
