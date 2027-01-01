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

namespace local_icpro\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_icpro\local\user_data;

/**
 * Personal data of Interactive Content Pro.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var array[] Tables with a learner and an activity, and the fields that are described and exported. */
    private const FIELDS = [
        'session' => ['state', 'clientstate', 'result', 'sebverified', 'timecreated', 'timesubmitted'],
        'telemetry' => ['verb', 'subcontent', 'mediatime', 'response', 'rawscore', 'maxscore', 'timecreated'],
        'integrity' => ['eventtype', 'severity', 'duration', 'timecreated'],
        'embedded' => ['rawscore', 'maxscore', 'scaled', 'timemodified'],
        'progress' => ['subcontent', 'scaled', 'watched', 'timemodified'],
        'submission' => ['prompt', 'response', 'graderid', 'rubricdata', 'feedback', 'scaled', 'timecreated', 'timegraded'],
        'recall' => ['question', 'answer', 'easiness', 'intervaldays', 'repetitions', 'nextreview', 'timereviewed'],
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $tables = self::FIELDS + [
            'live' => ['hostid', 'timecreated'],
            'config' => ['usermodified', 'timemodified'],
            'blueprint' => ['usermodified', 'timecreated'],
            'live_player' => ['nickname', 'score', 'timecreated'],
            'live_answer' => ['response', 'correct', 'points', 'elapsed', 'timecreated'],
        ];
        foreach ($tables as $table => $fields) {
            $fields = in_array($table, ['live', 'config', 'blueprint'], true) ? $fields : array_merge(['userid'], $fields);
            $collection->add_database_table(
                'local_icpro_' . $table,
                array_combine($fields, array_map(fn($field) => 'privacy:field:' . $field, $fields)),
                'privacy:table:' . $table
            );
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:files');
        $collection->add_user_preference('local_icpro_aijobs', 'privacy:aijobs');
        $collection->add_external_location_link('languagemodel', ['material' => 'privacy:ai:material'], 'privacy:ai');
        return $collection;
    }

    #[\Override]
    public static function export_user_preferences(int $userid) {
        $value = get_user_preferences('local_icpro_aijobs', null, $userid);
        if ($value !== null) {
            writer::export_user_preference(
                'local_icpro',
                'local_icpro_aijobs',
                $value,
                get_string('privacy:aijobs', 'local_icpro')
            );
        }
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $join = 'SELECT ctx.id FROM {context} ctx JOIN ';
        foreach (array_keys(self::FIELDS) as $table) {
            $list->add_from_sql($join . "{local_icpro_$table} t ON t.cmid = ctx.instanceid AND ctx.contextlevel = :level
                WHERE t.userid = :userid", ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        }
        foreach (user_data::STAFF as $table => $field) {
            $list->add_from_sql($join . "{local_icpro_$table} t ON t.cmid = ctx.instanceid AND ctx.contextlevel = :level
                WHERE t.$field = :userid", ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        }
        $list->add_from_sql($join . '{local_icpro_live} l ON l.cmid = ctx.instanceid AND ctx.contextlevel = :level
            JOIN {local_icpro_live_player} p ON p.liveid = l.id
            WHERE p.userid = :userid', ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $params = ['cmid' => $context->instanceid];
        foreach (array_keys(self::FIELDS) as $table) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_icpro_$table} WHERE cmid = :cmid", $params);
        }
        foreach (user_data::STAFF as $table => $field) {
            $userlist->add_from_sql($field, "SELECT $field FROM {local_icpro_$table} WHERE cmid = :cmid AND $field > 0", $params);
        }
        $userlist->add_from_sql('userid', 'SELECT p.userid FROM {local_icpro_live_player} p
            JOIN {local_icpro_live} l ON l.id = p.liveid WHERE l.cmid = :cmid', $params);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        $root = get_string('pluginname', 'local_icpro');
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $writer = writer::with_context($context);
            foreach (self::FIELDS as $table => $fields) {
                $rows = $DB->get_records(
                    'local_icpro_' . $table,
                    ['cmid' => $context->instanceid, 'userid' => $userid],
                    'id',
                    'id, ' . implode(', ', $fields)
                );
                $rows = self::without_secrets($context, $table, $rows, $userid);
                if ($rows) {
                    $writer->export_data(
                        [$root, get_string('privacy:path:' . $table, 'local_icpro')],
                        (object) ['rows' => array_values(array_map([self::class, 'readable'], $rows))]
                    );
                }
                foreach ($table === 'submission' ? $rows : [] as $row) {
                    $writer->export_area_files(
                        [$root, get_string('privacy:path:submission', 'local_icpro')],
                        'local_icpro',
                        \local_icpro\gradebook\rubric_grader::FILEAREA,
                        $row->id
                    );
                }
            }
            $graded = $DB->get_records(
                'local_icpro_submission',
                ['cmid' => $context->instanceid, 'graderid' => $userid],
                'id',
                'id, feedback, scaled, timegraded'
            );
            if ($graded) {
                $writer->export_data(
                    [$root, get_string('privacy:path:graded', 'local_icpro')],
                    (object) ['rows' => array_values(array_map([self::class, 'readable'], $graded))]
                );
            }
            $changed = array_filter([
                'settings' => $DB->get_records(
                    'local_icpro_config',
                    ['cmid' => $context->instanceid, 'usermodified' => $userid],
                    'id',
                    'id, timemodified'
                ),
                'blueprint' => $DB->get_records(
                    'local_icpro_blueprint',
                    ['cmid' => $context->instanceid, 'usermodified' => $userid],
                    'id',
                    'id, timecreated'
                ),
            ]);
            if ($changed) {
                $writer->export_data(
                    [$root, get_string('privacy:path:changed', 'local_icpro')],
                    (object) array_map(fn($rows) => array_values(array_map([self::class, 'readable'], $rows)), $changed)
                );
            }
            self::export_live($writer, $root, (int) $context->instanceid, $userid);
        }
    }

    /**
     * Leave out right answers and marks that the learner may not see yet.
     *
     * @param \context_module $context
     * @param string $table
     * @param \stdClass[] $rows
     * @param int $userid
     * @return \stdClass[]
     */
    private static function without_secrets(\context_module $context, string $table, array $rows, int $userid): array {
        $config = \local_icpro\local\config::get((int) $context->instanceid);
        [, $cm] = get_course_and_cm_from_cmid($context->instanceid);
        $hidden = $cm->modname === 'h5pactivity' && \local_icpro\local\submission_service::is_grade_hidden($cm, $userid);
        $drop = $config->shield && (!$config->reveal || $hidden) ? ['solutions'] : [];
        $drop = array_merge($drop, $hidden ? ['raw', 'max', 'rawscore', 'maxscore', 'scaled', 'rubricdata', 'feedback'] : []);
        foreach ($drop ? $rows : [] as $row) {
            foreach ($drop as $field) {
                unset($row->$field);
            }
            if ($table === 'session') {
                $items = json_decode((string) $row->result) ?: [];
                $row->result = json_encode(array_map(fn($item) => array_diff_key((array) $item, array_flip($drop)), $items));
            }
        }
        return $rows;
    }

    /**
     * Export live rounds.
     *
     * @param \core_privacy\local\request\content_writer $writer
     * @param string $root
     * @param int $cmid
     * @param int $userid
     */
    private static function export_live($writer, string $root, int $cmid, int $userid): void {
        global $DB;
        $data = array_filter([
            'hosted' => $DB->get_records('local_icpro_live', ['cmid' => $cmid, 'hostid' => $userid], 'id', 'id, timecreated'),
            'played' => $DB->get_records_sql('SELECT p.id, p.nickname, p.score, p.timecreated FROM {local_icpro_live_player} p
                JOIN {local_icpro_live} l ON l.id = p.liveid WHERE l.cmid = ? AND p.userid = ? ORDER BY p.id', [$cmid, $userid]),
            'answers' => $DB->get_records_sql('SELECT a.id, a.response, a.correct, a.points, a.elapsed, a.timecreated
                FROM {local_icpro_live_answer} a JOIN {local_icpro_live} l ON l.id = a.liveid
                WHERE l.cmid = ? AND a.userid = ? ORDER BY a.id', [$cmid, $userid]),
        ]);
        if ($data) {
            $writer->export_data(
                [$root, get_string('privacy:path:live', 'local_icpro')],
                (object) array_map(fn($rows) => array_values(array_map([self::class, 'readable'], $rows)), $data)
            );
        }
    }

    /**
     * Row with dates people can read.
     *
     * @param \stdClass $row
     * @return \stdClass
     */
    private static function readable(\stdClass $row): \stdClass {
        $row = clone $row;
        unset($row->id);
        foreach ((array) $row as $name => $value) {
            if ((str_starts_with($name, 'time') || $name === 'nextreview') && $value) {
                $row->$name = transform::datetime($value);
            }
        }
        return $row;
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context instanceof \context_module) {
            user_data::delete_for_module((int) $context->instanceid);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_module) {
                user_data::delete_for_module((int) $context->instanceid, [(int) $contextlist->get_user()->id]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context() instanceof \context_module) {
            user_data::delete_for_module((int) $userlist->get_context()->instanceid, array_map('intval', $userlist->get_userids()));
        }
    }
}
