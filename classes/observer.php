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

namespace local_icpro;

use local_icpro\analytics\spaced_rep;
use local_icpro\local\config;
use local_icpro\local\milestones;
use local_icpro\local\package;
use local_icpro\shield\server_grader;

/**
 * Reacts to events of other parts of Moodle.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * An activity without the player got a result: keep milestones and cards up to date there too.
     *
     * @param \mod_h5pactivity\event\statement_received $event
     */
    public static function statement_received(\mod_h5pactivity\event\statement_received $event): void {
        $cmid = (int) $event->contextinstanceid;
        if (!config::site_enabled() || config::needs_player(config::get($cmid))) {
            return;
        }
        $statement = json_decode(json_encode($event->other));
        $max = (float) ($statement->result->score->max ?? 0);
        if ($max <= 0) {
            return;
        }
        $id = server_grader::subcontent((string) ($statement->object->id ?? ''));
        $raw = (float) ($statement->result->score->raw ?? 0);
        milestones::reached($cmid, (int) $event->userid, $id, $raw / $max);
        $cm = get_fast_modinfo($event->courseid)->get_cm($cmid);
        if ($raw < $max && spaced_rep::is_enabled()) {
            $file = package::of_activity($cmid);
            $item = (object) ['id' => $id, 'question' => null, 'prompt' => '', 'raw' => $raw, 'max' => $max];
            if ($file) {
                \local_icpro\local\submission_service::describe([$item], package::snapshot($file));
                spaced_rep::learn($cm, (int) $event->userid, [$item]);
            }
        }
        milestones::notify($cm, (int) $event->userid);
    }

    /**
     * An activity was deleted.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        config::delete((int) $event->objectid);
    }

    /**
     * An activity or a part of it was changed.
     *
     * @param \core\event\base $event
     */
    public static function module_updated(\core\event\base $event): void {
        $cmid = (int) $event->contextinstanceid;
        $file = ($event->other['modulename'] ?? '') === 'h5pactivity' ? package::of_activity($cmid) : null;
        if ($file) {
            milestones::forget_lengths($cmid, (int) $file->get_timemodified());
        }
        if (config::get($cmid)->embedded) {
            \local_icpro\gradebook\embedded_sync::settings_changed($cmid);
        }
    }

    /**
     * An item of the content bank was changed: linked activities follow.
     *
     * @param \core\event\contentbank_content_updated $event
     */
    public static function content_updated(\core\event\contentbank_content_updated $event): void {
        \local_icpro\studio\blueprints::content_changed((int) $event->objectid);
    }

    /**
     * An item of the content bank was deleted.
     *
     * @param \core\event\contentbank_content_deleted $event
     */
    public static function content_deleted(\core\event\contentbank_content_deleted $event): void {
        global $DB;
        $DB->delete_records('local_icpro_pool', ['contentid' => $event->objectid]);
        $DB->delete_records('local_icpro_blueprint', ['contentid' => $event->objectid]);
        $DB->set_field('local_icpro_remedy', 'contentid', 0, ['contentid' => $event->objectid]);
    }

    /**
     * A course was emptied for new learners. Attempts of H5P activities go when the teacher has asked for it, and what the
     * plugin has collected about them goes with them.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        global $DB;
        $options = (array) ($event->other['reset_options'] ?? []);
        if (empty($options['reset_h5pactivity']) && empty($options['reset_gradebook_grades'])) {
            return;
        }
        $context = \context_course::instance($event->courseid);
        foreach ($DB->get_fieldset_select('course_modules', 'id', 'course = ?', [$context->instanceid]) as $cmid) {
            local\user_data::delete_for_module((int) $cmid);
            gradebook\embedded_sync::reset_grades((int) $cmid);
        }
    }
}
