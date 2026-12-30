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

namespace local_icpro\local;

/**
 * Deletes what the plugin knows about people. Used by the privacy functions, the course reset and the clean-up task.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_data {
    /** @var string[] Tables with cmid and userid. */
    public const TABLES = ['session', 'telemetry', 'integrity', 'embedded', 'progress', 'submission', 'recall'];

    /**
     * Delete the data of one activity.
     *
     * @param int $cmid
     * @param int[]|null $userids Only these people.
     */
    public static function delete_for_module(int $cmid, ?array $userids = null): void {
        global $DB;
        if ($userids === []) {
            return;
        }
        [$where, $params] = $userids === null ? ['', []] : $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $where = $where === '' ? '' : " AND userid $where";
        $params['cmid'] = $cmid;
        $context = \context_module::instance($cmid, IGNORE_MISSING);
        if ($context) {
            foreach ($DB->get_fieldset_select('local_icpro_submission', 'id', 'cmid = :cmid' . $where, $params) as $id) {
                get_file_storage()->delete_area_files($context->id, 'local_icpro', 'recording', $id);
            }
        }
        foreach (self::TABLES as $table) {
            $DB->delete_records_select('local_icpro_' . $table, 'cmid = :cmid' . $where, $params);
        }
        foreach (['live_answer', 'live_player'] as $table) {
            $DB->delete_records_select(
                'local_icpro_' . $table,
                'liveid IN (SELECT l.id FROM {local_icpro_live} l WHERE l.cmid = :cmid)' . $where,
                $params
            );
        }
        if ($userids === null) {
            foreach ($DB->get_fieldset_select('local_icpro_live', 'id', 'cmid = ?', [$cmid]) as $id) {
                \local_icpro\live\session_manager::delete((int) $id);
            }
            return;
        }
        // A round belongs to everybody who took part, and a grade to the learner: only the names of the teachers go.
        foreach (['live' => 'hostid', 'submission' => 'graderid'] as $table => $field) {
            [$insql, $values] = $DB->get_in_or_equal($userids);
            $DB->set_field_select('local_icpro_' . $table, $field, 0, "cmid = ? AND $field $insql", array_merge([$cmid], $values));
        }
    }

    /**
     * Delete old events and what nobody needs any more.
     *
     * @param int $days Age of events in days.
     */
    public static function clean_up(int $days): void {
        global $DB;
        if ($days > 0) {
            foreach (['telemetry', 'integrity'] as $table) {
                $DB->delete_records_select('local_icpro_' . $table, 'timecreated < ?', [time() - $days * DAYSECS]);
            }
            $old = $DB->get_fieldset_select('local_icpro_live', 'id', 'timecreated < ?', [time() - $days * DAYSECS]);
            foreach ($old as $id) {
                \local_icpro\live\session_manager::delete((int) $id);
            }
        }
        // Sessions that never led to a submission.
        $DB->delete_records_select('local_icpro_session', 'timesubmitted = 0 AND timemodified < ?', [time() - 30 * DAYSECS]);
        \local_icpro\live\session_manager::end_forgotten();
    }
}
