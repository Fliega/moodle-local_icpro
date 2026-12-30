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
 * Callbacks of Interactive Content Pro.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the section to the settings of an activity.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function local_icpro_coursemodule_standard_elements($formwrapper, $mform) {
    \local_icpro\form\module_section::add($formwrapper, $mform);
}

/**
 * Show the values of the activity itself where it shares a field with the grade for embedded H5P.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function local_icpro_coursemodule_definition_after_data($formwrapper, $mform) {
    \local_icpro\form\module_section::show_own_grade($formwrapper, $mform);
}

/**
 * Check the section.
 *
 * @param moodleform_mod $formwrapper
 * @param array $data
 * @return array Errors by field name.
 */
function local_icpro_coursemodule_validation($formwrapper, $data) {
    if (!empty($data['coursemodule'])) {
        \local_icpro\gradebook\embedded_sync::remember_grade_item((int) $data['coursemodule']);
    }
    return \local_icpro\form\module_section::validate($data);
}

/**
 * Store the section.
 *
 * @param stdClass $data
 * @param stdClass $course
 * @return stdClass
 */
function local_icpro_coursemodule_edit_post_actions($data, $course) {
    \local_icpro\form\module_section::save($data);
    return $data;
}

/**
 * Refuse results that a browser sends past the player.
 *
 * @param stdClass $function
 * @param array $params
 * @return bool Always false: the web service goes on as usual.
 */
function local_icpro_override_webservice_execution($function, $params) {
    \local_icpro\local\guard::check_webservice($function->name, $params);
    return false;
}

/**
 * Link in the menu of an activity and of a course.
 *
 * @param settings_navigation $nav
 * @param context $context
 */
function local_icpro_extend_settings_navigation(settings_navigation $nav, context $context) {
    \local_icpro\local\navigation::extend($nav, $context);
}

/**
 * Send files of the plugin.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool
 */
function local_icpro_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;
    if ($filearea !== \local_icpro\gradebook\rubric_grader::FILEAREA || !$context instanceof context_module) {
        return false;
    }
    require_login($course, false, $cm);
    $itemid = (int) array_shift($args);
    $row = $DB->get_record('local_icpro_submission', ['id' => $itemid, 'cmid' => $context->instanceid]);
    if (!$row) {
        return false;
    }
    $cminfo = get_fast_modinfo($course)->get_cm($context->instanceid);
    $own = (int) $row->userid === (int) $USER->id;
    if (
        !$own && !(has_capability('local/icpro:grade', $context)
            && \local_icpro\local\groups::may_see($cminfo, (int) $row->userid))
    ) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'local_icpro', $filearea, $itemid, '/', (string) end($args));
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * A course is deleted. Moodle sends no event for its activities then.
 *
 * @param stdClass $course
 */
function local_icpro_pre_course_delete($course) {
    global $DB;
    foreach ($DB->get_fieldset_select('course_modules', 'id', 'course = ?', [$course->id]) as $cmid) {
        \local_icpro\local\config::delete((int) $cmid);
    }
}

/**
 * Checks for the page "System status".
 *
 * @return \core\check\check[]
 */
function local_icpro_status_checks(): array {
    return [new \local_icpro\check\protection()];
}
