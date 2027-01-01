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

/**
 * Finds H5P activities across courses.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_search {
    /** @var int Most results. */
    public const LIMIT = 200;

    /** @var int Most steps of a search in which a teacher may change few of the results. */
    private const STEPS = 25;

    /**
     * Activities the current person may link to a master.
     *
     * @param \stdClass $course Its activities are shown without a search.
     * @param string $search Part of the name of a course or an activity.
     * @return array[] With value and name.
     */
    public static function for_blueprints(\stdClass $course, string $search): array {
        $rows = [];
        // The first results of a large site can all belong to others, so the search goes on until the list is full.
        for ($step = 0; $step < self::STEPS && count($rows) < self::LIMIT; $step++) {
            $found = self::find($search, 0, $search === '' ? (int) $course->id : 0, $step * self::LIMIT);
            $rows += array_filter($found, fn($row) => blueprints::may_change((int) $row->cmid));
            if (count($found) < self::LIMIT) {
                break;
            }
        }
        $rows = array_slice($rows, 0, self::LIMIT);
        return array_values(array_map(fn($row) => ['value' => $row->cmid, 'name' => self::name($row)], $rows));
    }

    /**
     * Name of a course and its activity as plain text.
     *
     * @param \stdClass $row
     * @return string
     */
    public static function name(\stdClass $row): string {
        return format_string($row->coursename, true, ['escape' => false]) . ': '
            . format_string($row->activityname, true, ['escape' => false]);
    }

    /**
     * Activities by name and category.
     *
     * @param string $search
     * @param int $categoryid Category with everything below it, or 0.
     * @param int $courseid Course, or 0.
     * @param int $from Number of results to leave out.
     * @return \stdClass[] With cmid, coursename and activityname.
     */
    public static function find(string $search, int $categoryid, int $courseid = 0, int $from = 0): array {
        global $DB;
        $where = ['cm.deletioninprogress = 0'];
        $params = [];
        if ($search !== '') {
            $where[] = '(' . $DB->sql_like('c.fullname', ':course', false, false) . ' OR '
                . $DB->sql_like('a.name', ':activity', false, false) . ')';
            $params['course'] = $params['activity'] = '%' . $DB->sql_like_escape($search) . '%';
        }
        if ($courseid) {
            $where[] = 'c.id = :courseid';
            $params['courseid'] = $courseid;
        }
        if ($categoryid) {
            $where[] = '(cc.id = :categoryid OR ' . $DB->sql_like('cc.path', ':path') . ')';
            $params['categoryid'] = $categoryid;
            $params['path'] = '%/' . $categoryid . '/%';
        }
        return $DB->get_records_sql('SELECT cm.id AS cmid, c.fullname AS coursename, a.name AS activityname
              FROM {course_modules} cm
              JOIN {modules} m ON m.id = cm.module AND m.name = \'h5pactivity\'
              JOIN {h5pactivity} a ON a.id = cm.instance
              JOIN {course} c ON c.id = cm.course
              JOIN {course_categories} cc ON cc.id = c.category
             WHERE ' . implode(' AND ', $where) . ' ORDER BY c.fullname, a.name, cm.id', $params, $from, self::LIMIT);
    }
}
