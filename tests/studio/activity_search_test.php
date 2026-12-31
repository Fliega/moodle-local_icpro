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
 * Lists of activities for blueprints and for changes in many courses.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\studio\activity_search
 * @covers \local_icpro\studio\bulk_manager
 */
final class activity_search_test extends \advanced_testcase {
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
     * Teachers see only what they may change, and search signs are plain letters.
     */
    public function test_search(): void {
        global $DB;
        $make = fn(\stdClass $course, string $name) => (int) $this->getDataGenerator()->create_module(
            'h5pactivity',
            ['course' => $course->id, 'name' => $name]
        )->cmid;
        $foreign = $this->getDataGenerator()->create_course(['fullname' => 'Another course']);
        $mine = $make($this->course, 'Growth of 50% & more');
        $other = $make($this->course, 'Growth of 500 plants');
        $make($foreign, 'Growth elsewhere');
        $gone = $make($this->course, 'Growth, deleted');
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $gone]);
        $names = fn(string $search) => array_column(activity_search::for_blueprints($this->course, $search), 'value');

        $this->assertCount(3, $names('growth'));
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        assign_capability(
            'local/icpro:manageblueprints',
            CAP_ALLOW,
            $DB->get_field('role', 'id', ['shortname' => 'editingteacher']),
            \context_system::instance()->id,
            true
        );
        $this->assertEqualsCanonicalizing([$mine, $other], $names('GROWTH'));
        $this->assertEquals([$mine], $names('50%'));
        $this->assertEqualsCanonicalizing([$mine, $other], $names(''));
        $this->assertSame([], $names('elsewhere'));
        $row = activity_search::for_blueprints($this->course, '50%')[0];
        $this->assertStringEndsWith(': Growth of 50% & more', $row['name']);
    }

    /**
     * The activity of a teacher is found also behind hundreds of others.
     */
    public function test_search_on_a_large_site(): void {
        global $DB;
        $DB->set_field('course', 'fullname', 'Zoology', ['id' => $this->course->id]);
        $mine = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $this->course->id, 'name' => 'Quiz']);
        $foreign = $this->getDataGenerator()->create_course(['fullname' => 'Algebra']);
        $first = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $foreign->id, 'name' => 'Quiz']);
        $row = (array) $DB->get_record('course_modules', ['id' => $first->cmid]);
        unset($row['id']);
        $DB->insert_records('course_modules', array_fill(0, activity_search::LIMIT + 10, (object) $row));
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        assign_capability(
            'local/icpro:manageblueprints',
            CAP_ALLOW,
            $DB->get_field('role', 'id', ['shortname' => 'editingteacher']),
            \context_course::instance($this->course->id)->id,
            true
        );
        $this->setUser($teacher);
        $this->assertEquals([$mine->cmid], array_column(activity_search::for_blueprints($this->course, 'quiz'), 'value'));
    }

    /**
     * Categories with everything below them, for the change of many activities.
     */
    public function test_categories(): void {
        $parent = $this->getDataGenerator()->create_category();
        $child = $this->getDataGenerator()->create_category(['parent' => $parent->id]);
        $course = $this->getDataGenerator()->create_course(['category' => $child->id]);
        $inside = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $course->id, 'name' => 'Leaf']);
        $this->getDataGenerator()->create_module('h5pactivity', ['course' => $this->course->id, 'name' => 'Leaf']);
        $this->assertCount(2, activity_search::find('leaf', 0));
        $this->assertEquals([$inside->cmid], array_keys(activity_search::find('leaf', (int) $parent->id)));
        $this->assertEquals([$inside->cmid], array_keys(activity_search::find('', (int) $child->id)));
    }

    /**
     * The buttons below the H5P change in the chosen activities, and other display options stay.
     */
    public function test_display_options(): void {
        global $DB;
        $core = (new \core_h5p\factory())->get_core();
        $shown = fn($activity) => (array) \core_h5p\helper::decode_display_options(
            $core,
            (int) $DB->get_field('h5pactivity', 'displayoptions', ['id' => $activity->id])
        );
        $first = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $this->course->id]);
        $second = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $this->course->id]);
        $before = $shown($second);
        $this->assertSame(1, bulk_manager::apply([(int) $first->cmid], ['shield' => 1], ['export' => true, 'embed' => true]));
        $this->assertTrue($shown($first)['export']);
        bulk_manager::apply([(int) $first->cmid], [], ['export' => false]);
        $this->assertFalse($shown($first)['export']);
        $this->assertTrue($shown($first)['embed']);
        $this->assertSame($before, $shown($second));
        $this->assertSame(1, \local_icpro\local\config::get((int) $first->cmid)->shield);
    }
}
