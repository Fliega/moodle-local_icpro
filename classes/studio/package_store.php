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

namespace local_icpro\studio;

use local_icpro\local\package;
use local_icpro\local\pool;

/**
 * Packages of a course that can be read and exchanged: activities and items of the content bank.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class package_store {
    /**
     * Packages the current person may change.
     *
     * @param \stdClass $course
     * @return \stdClass[] By key ("a12" for activities, "c5" for items), with key, name, type and url.
     */
    public static function all(\stdClass $course): array {
        global $DB, $USER;
        $list = [];
        foreach (get_fast_modinfo($course)->get_instances_of('h5pactivity') as $cm) {
            if (has_capability('moodle/course:manageactivities', $cm->context) && !$cm->deletioninprogress) {
                $list['a' . $cm->id] = (object) ['key' => 'a' . $cm->id, 'type' => 'activity',
                    'name' => $cm->get_formatted_name(['escape' => false]), 'url' => $cm->url];
            }
        }
        $context = \context_course::instance($course->id);
        if (has_capability('moodle/contentbank:access', $context)) {
            $rows = $DB->get_records(
                'contentbank_content',
                ['contextid' => $context->id, 'contenttype' => 'contenttype_h5p'],
                'name, id',
                '*',
                0,
                1000
            );
            foreach ($rows as $row) {
                $own = (int) $row->usercreated === (int) $USER->id;
                if (
                    ($own && has_capability('moodle/contentbank:manageowncontent', $context))
                        || has_capability('moodle/contentbank:manageanycontent', $context)
                ) {
                    $list['c' . $row->id] = (object) ['key' => 'c' . $row->id, 'type' => 'bank',
                        'name' => format_string($row->name, true, ['context' => $context, 'escape' => false]),
                        'url' => new \moodle_url('/contentbank/view.php', ['id' => $row->id])];
                }
            }
        }
        return $list;
    }

    /**
     * File of a package.
     *
     * @param string $key
     * @return \stored_file|null
     */
    public static function file(string $key): ?\stored_file {
        $id = (int) substr($key, 1);
        return $key[0] === 'a' ? package::of_activity($id) : pool::file($id);
    }

    /**
     * Exchange a package. A file that is only a link into the content bank is replaced by a copy.
     *
     * @param string $key
     * @param string $path
     */
    public static function replace(string $key, string $path): void {
        global $DB, $USER;
        $old = self::file($key);
        $file = get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => $old->get_filename(),
            'userid' => $USER->id,
        ], $path);
        $id = (int) substr($key, 1);
        if ($key[0] === 'a') {
            self::replace_in_activity($id, $file);
        } else {
            $row = $DB->get_record('contentbank_content', ['id' => $id], '*', MUST_EXIST);
            $content = new \contenttype_h5p\content($row);
            self::forget_deployed($old);
            $content->import_file($file);
            $content->update_content();
        }
        $file->delete();
    }

    /**
     * Exchange the package of an activity.
     *
     * @param int $cmid
     * @param \stored_file $file
     */
    public static function replace_in_activity(int $cmid, \stored_file $file): void {
        global $DB;
        $context = \context_module::instance($cmid);
        $storage = get_file_storage();
        foreach ($storage->get_area_files($context->id, 'mod_h5pactivity', 'package', 0, 'id', false) as $old) {
            self::forget_deployed($old);
        }
        $storage->delete_area_files($context->id, 'mod_h5pactivity', 'package');
        $storage->create_file_from_storedfile(['contextid' => $context->id, 'component' => 'mod_h5pactivity',
            'filearea' => 'package', 'itemid' => 0, 'filepath' => '/', 'filename' => $file->get_filename()], $file);
        $cm = get_coursemodule_from_id('h5pactivity', $cmid, 0, false, MUST_EXIST);
        $DB->set_field('h5pactivity', 'timemodified', time(), ['id' => $cm->instance]);
        \local_icpro\local\milestones::forget_lengths($cmid, time());
        rebuild_course_cache((int) $cm->course, true);
    }

    /**
     * Delete the unpacked copy, so that the player unpacks the new package.
     *
     * @param \stored_file $file
     */
    private static function forget_deployed(\stored_file $file): void {
        $h5p = \core_h5p\api::get_content_from_pathnamehash($file->get_pathnamehash());
        if ($h5p) {
            \core_h5p\api::delete_content($h5p, new \core_h5p\factory());
        }
    }
}
