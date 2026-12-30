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
 * Takes a recording of the content type Audio Recorder.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
require('../../config.php');

$id = required_param('id', PARAM_INT);
$token = required_param('token', PARAM_ALPHANUM);
$item = optional_param('item', 0, PARAM_INT);
$subcontent = optional_param('subcontent', '', PARAM_ALPHANUMEXT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'h5pactivity');
$PAGE->set_url(new moodle_url('/local/icpro/upload.php'));
require_login($course, false, $cm, false, true);
require_sesskey();
require_capability('mod/h5pactivity:view', $cm->context);

\local_icpro\gradebook\recordings::store($cm, $token, $item, $subcontent, $_FILES['recording'] ?? []);
echo json_encode(['stored' => true]);
