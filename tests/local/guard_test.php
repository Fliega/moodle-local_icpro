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
 * Ways around the player.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\local\guard
 * @covers \local_icpro\local\groups
 */
final class guard_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    /** @var \local_icpro_generator Generator of the plugin. */
    private \local_icpro_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
    }

    /**
     * A learner cannot send marks past the player, however the address of the activity is written.
     */
    public function test_foreign_statements(): void {
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q')]),
            ['shield' => 1]
        );
        $this->setUser($this->student);
        foreach (['', '?subContentId=q', '.0'] as $end) {
            $statement = ['object' => ['id' => \core_xapi\iri::generate($cm->context->id . $end, 'activity')]];
            foreach ([$statement, [$statement]] as $request) {
                try {
                    guard::check_webservice(
                        'core_xapi_statement_post',
                        ['component' => 'mod_h5pactivity', 'requestjson' => json_encode($request)]
                    );
                    $this->fail('Not refused: ' . $end);
                } catch (\moodle_exception $e) {
                    $this->assertSame('error_protected', $e->errorcode);
                }
            }
        }
        config::save($cm->id, ['shield' => 0]);
        guard::check_webservice(
            'core_xapi_statement_post',
            ['component' => 'mod_h5pactivity', 'requestjson' => json_encode($statement)]
        );
    }

    /**
     * Files that hold the answers.
     */
    public function test_files(): void {
        global $DB;
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q')]),
            ['shield' => 1]
        );
        $file = package::of_activity($cm->id);
        $h5pid = $DB->insert_record('h5p', (object) ['jsoncontent' => '{}', 'mainlibraryid' => 1,
            'pathnamehash' => $file->get_pathnamehash(),
            'contenthash' => $file->get_contenthash(), 'timecreated' => 1, 'timemodified' => 1, 'displayoptions' => 0]);
        $system = \context_system::instance()->id;
        $requests = [
            [$cm->context->id, 'mod_h5pactivity', 'package', ['0', 'test.h5p']],
            [$system, 'core_h5p', 'content', [(string) $h5pid, 'content.json']],
            [$system, 'core_h5p', 'content', [(string) $h5pid, 'CONTENT.JSON']],
            [$system, 'core_h5p', 'export', ['0', "test-$h5pid.h5p"]],
        ];
        foreach ($requests as [$contextid, $component, $area, $args]) {
            $this->setUser($this->student);
            $this->assertFalse(guard::may_read_file($contextid, $component, $area, $args, true), "$component/$area");
            $this->setAdminUser();
            $this->assertTrue(guard::may_read_file($contextid, $component, $area, $args, true));
            $this->assertFalse(guard::may_read_file($contextid, $component, $area, $args, false));
        }
        $this->setUser($this->student);
        $this->assertTrue(guard::may_read_file($system, 'core_h5p', 'content', [(string) $h5pid, 'images', 'leaf.png'], true));
        config::save($cm->id, ['shield' => 0]);
        $this->assertTrue(guard::may_read_file($cm->context->id, 'mod_h5pactivity', 'package', ['0', 'test.h5p'], true));
    }

    /**
     * In separate groups a teacher sees the own group, and nobody without a group.
     */
    public function test_separate_groups(): void {
        global $DB;
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q')]),
            [],
            ['groupmode' => SEPARATEGROUPS]
        );
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->setUser($teacher);
        $this->assertFalse(groups::may_see($cm, (int) $this->student->id));
        $this->assertSame('1 = 0', groups::sql($cm, 'u.id')[0]);
        groups_add_member($group, $teacher);
        groups_add_member($group, $this->student);
        $this->assertTrue(groups::may_see($cm, (int) $this->student->id));
        $this->assertFalse(groups::may_see($cm, (int) $other->id));
        [$sql, $params] = groups::sql($cm, 'u.id');
        $seen = $DB->get_fieldset_sql("SELECT u.id FROM {user} u WHERE $sql", $params);
        $this->assertEqualsCanonicalizing([$teacher->id, $this->student->id], $seen);
    }
}
