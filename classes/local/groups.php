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
 * Limits lists of people to those the current person may see.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class groups {
    /**
     * Condition for a column with user ids.
     *
     * Follows the group mode and the menu on the page. In separate groups, a teacher without a group sees nobody, and
     * groups that are not made for activities count for nothing.
     *
     * @param \cm_info $cm
     * @param string $column
     * @return array SQL and named parameters.
     */
    public static function sql(\cm_info $cm, string $column): array {
        global $DB, $USER;
        $all = has_capability('moodle/site:accessallgroups', $cm->context);
        $separate = (int) groups_get_activity_groupmode($cm) === SEPARATEGROUPS && !$all;
        $group = (int) groups_get_activity_group($cm, true);
        if ($separate) {
            $own = self::ids($cm, (int) $USER->id);
            $ids = $group ? array_intersect($own, [$group]) : $own;
            if (!$ids) {
                return ['1 = 0', []];
            }
        } else if (!$group) {
            return ['1 = 1', []];
        } else {
            $ids = [$group];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($ids), SQL_PARAMS_NAMED, 'icg');
        return ["$column IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid $insql)", $params];
    }

    /**
     * Whether the current person may see data of somebody.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return bool
     */
    public static function may_see(\cm_info $cm, int $userid): bool {
        global $USER;
        if (
            (int) groups_get_activity_groupmode($cm) !== SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $cm->context)
        ) {
            return true;
        }
        $own = self::ids($cm, (int) $USER->id);
        $theirs = self::ids($cm, $userid);
        return (bool) array_intersect($own, $theirs);
    }

    /**
     * Groups of somebody that separate the people of an activity.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return int[]
     */
    private static function ids(\cm_info $cm, int $userid): array {
        return array_keys(groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id', false, true));
    }
}
