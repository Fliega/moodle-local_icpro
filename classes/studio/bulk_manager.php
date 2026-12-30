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

use local_icpro\local\config;

/**
 * Changes many activities at once.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_manager {
    /**
     * Change activities.
     *
     * @param int[] $cmids
     * @param array $changes Settings of this plugin.
     * @param bool[] $display Buttons of H5P that are shown or hidden: export, embed and copyright.
     * @return int Number of activities.
     */
    public static function apply(array $cmids, array $changes, array $display): int {
        global $DB;
        $helper = new \core_h5p\helper();
        $core = (new \core_h5p\factory())->get_core();
        $courses = [];
        foreach ($cmids as $cmid) {
            $cm = get_coursemodule_from_id('h5pactivity', $cmid, 0, false, MUST_EXIST);
            if ($changes) {
                config::save((int) $cm->id, $changes);
            }
            if ($display) {
                $old = (int) $DB->get_field('h5pactivity', 'displayoptions', ['id' => $cm->instance]);
                $options = (object) array_merge((array) $helper::decode_display_options($core, $old), $display);
                $DB->update_record('h5pactivity', (object) ['id' => $cm->instance, 'timemodified' => time(),
                    'displayoptions' => $helper::get_display_options($core, $options)]);
            }
            $courses[$cm->course] = true;
        }
        foreach (array_keys($courses) as $courseid) {
            rebuild_course_cache($courseid, true);
        }
        return count($cmids);
    }
}
