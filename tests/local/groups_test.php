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
 * Who sees whom in separate groups.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\local\groups
 */
final class groups_test extends \advanced_testcase {
    /**
     * Learners whom a tutor sees, in lists and one by one.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param \stdClass[] $students
     * @return string[] First names.
     */
    private function seen(\stdClass $course, int $cmid, array $students): array {
        global $DB;
        $cm = get_fast_modinfo($course)->get_cm($cmid);
        [$sql, $params] = groups::sql($cm, 'u.id');
        [$insql, $ids] = $DB->get_in_or_equal(array_column($students, 'id'), SQL_PARAMS_NAMED);
        $list = $DB->get_fieldset_sql(
            "SELECT u.firstname FROM {user} u WHERE $sql AND u.id $insql ORDER BY u.firstname",
            $params + $ids
        );
        foreach ($students as $student) {
            $this->assertSame(in_array($student->firstname, $list), groups::may_see($cm, (int) $student->id), $student->firstname);
        }
        return $list;
    }

    /**
     * Only groups that are made for activities count. Others, such as "Needs extra time", must not open the answers of a class.
     */
    public function test_separate_groups(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $activity = $generator->create_module('h5pactivity', ['course' => $course->id]);
        $students = [];
        foreach (['Aylin', 'Björn', 'Chiara'] as $name) {
            $students[$name] = $generator->create_and_enrol($course, 'student', ['firstname' => $name]);
        }
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $monday = $generator->create_group(['courseid' => $course->id, 'name' => 'Monday']);
        $time = $generator->create_group(['courseid' => $course->id, 'name' => 'Extra time', 'participation' => 0,
            'visibility' => GROUPS_VISIBILITY_MEMBERS]);
        $join = fn($group, $user) => $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        $join($monday, $students['Aylin']);
        $join($time, $students['Björn']);

        $this->setUser($tutor);
        $this->assertSame([], $this->seen($course, $activity->cmid, $students));
        $join($time, $tutor);
        $this->assertSame([], $this->seen($course, $activity->cmid, $students));
        $join($monday, $tutor);
        $this->assertSame(['Aylin'], $this->seen($course, $activity->cmid, $students));

        $this->setAdminUser();
        $this->assertSame(['Aylin', 'Björn', 'Chiara'], $this->seen($course, $activity->cmid, $students));
    }
}
