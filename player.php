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
 * Shows an H5P with the functions of the plugin. It takes the place of the page of core for embedded H5P.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

$id = required_param('id', PARAM_INT);
$url = optional_param('url', '', PARAM_LOCALURL);

[$course, $cm] = get_course_and_cm_from_cmid($id);
$pageurl = new moodle_url('/local/icpro/player.php', $url === '' ? ['id' => $cm->id] : ['id' => $cm->id, 'url' => $url]);
$PAGE->set_url($pageurl);
require_login($course, true, $cm);
if ($url === '') {
    $page = new \local_icpro\local\activity_player($cm);
} else {
    // Core checks the access to the file like a login to its course, which only works before the page has a theme.
    $page = new \local_icpro\local\embedded_player($cm, $url);
    $PAGE->set_cm($cm, $course);
}

\local_icpro\local\navigation::bare($PAGE);
$PAGE->add_body_class('icpro-embedded');
$PAGE->set_title($cm->get_formatted_name());
$PAGE->set_heading($cm->get_formatted_name());
\local_icpro\local\player_renderer_factory::install($PAGE);

try {
    $content = $page->render($OUTPUT);
} catch (moodle_exception $e) {
    // The error page of core has no height inside of the frame, so the learner would look at an empty space.
    $text = $e->getMessage() . ($CFG->debugdeveloper && $e->debuginfo ? " ($e->debuginfo)" : '');
    $content = \local_icpro\local\base_player::notice($OUTPUT, get_string('error'), $text);
}
echo $OUTPUT->header();
echo $content;
echo $OUTPUT->footer();
