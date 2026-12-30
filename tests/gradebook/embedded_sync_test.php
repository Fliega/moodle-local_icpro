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

namespace local_icpro\gradebook;

use local_icpro\local\config;

/**
 * Grades of embedded H5P.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\gradebook\embedded_sync
 */
final class embedded_sync_test extends \advanced_testcase {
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
     * Page with embedded files.
     *
     * @param string[] $names
     * @return \cm_info
     */
    private function page(array $names): \cm_info {
        $html = implode('', array_map(fn($name) => '<div class="h5p-placeholder">@@PLUGINFILE@@/' . $name . '</div>', $names));
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'content' => $html,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $context = \context_module::instance($page->cmid);
        foreach ($names as $index => $name) {
            get_file_storage()->create_file_from_pathname(
                ['contextid' => $context->id, 'component' => 'mod_page',
                'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => $name],
                $this->generator->package($this->generator->question_set([$this->generator->choice("q$index")]))
            );
        }
        config::save($page->cmid, ['embedded' => 1, 'embeddedmax' => 50]);
        embedded_sync::settings_changed($page->cmid);
        return get_fast_modinfo($this->course->id)->get_cm($page->cmid);
    }

    /**
     * Address of an embedded file.
     *
     * @param \cm_info $cm
     * @param string $name
     * @return string
     */
    private function url(\cm_info $cm, string $name): string {
        return \moodle_url::make_pluginfile_url($cm->context->id, 'mod_page', 'content', 0, '/', $name)->out(false);
    }

    /**
     * Statement with a result.
     *
     * @param float $raw
     * @param float $max
     * @return \stdClass[]
     */
    private function scored(float $raw, float $max): array {
        return [json_decode(json_encode(['result' => ['score' => ['raw' => $raw, 'max' => $max]]]))];
    }

    /**
     * Two H5P make one grade; the best result counts, and the activity is done with the last one.
     */
    public function test_grade(): void {
        $cm = $this->page(['a.h5p', 'b.h5p']);
        $this->assertCount(2, embedded_sync::items($cm));
        $this->setUser($this->student);
        $this->assertSame(
            ['stored' => true, 'done' => 1, 'total' => 2],
            embedded_sync::store($cm, $this->url($cm, 'a.h5p'), $this->scored(3, 4))
        );
        embedded_sync::store($cm, $this->url($cm, 'a.h5p'), $this->scored(1, 4));
        $grade = fn() => (float) grade_get_grades($this->course->id, 'mod', 'page', $cm->instance, $this->student->id)
            ->items[0]->grades[$this->student->id]->grade;
        $this->assertEqualsWithDelta(18.75, $grade(), 0.001);
        $completion = new \completion_info($this->course);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm, false, $this->student->id)->completionstate);
        embedded_sync::store($cm, $this->url($cm, 'b.h5p'), $this->scored(9, 4));
        $this->assertEqualsWithDelta(43.75, $grade(), 0.001);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $this->student->id)->completionstate);
    }

    /**
     * Files of other places and results of teachers do not count.
     */
    public function test_refused(): void {
        global $DB;
        $cm = $this->page(['a.h5p']);
        $other = $this->page(['c.h5p']);
        $this->assertFalse(embedded_sync::store($cm, $this->url($cm, 'a.h5p'), $this->scored(1, 1))['stored']);
        $this->setUser($this->student);
        $this->assertFalse(embedded_sync::store($cm, $this->url($other, 'c.h5p'), $this->scored(1, 1))['stored']);
        $this->assertFalse(embedded_sync::store($cm, 'https://example.org/a.h5p', $this->scored(1, 1))['stored']);
        $this->assertSame(0, $DB->count_records('local_icpro_embedded'));
    }

    /**
     * Switched off, the grade item goes.
     */
    public function test_switched_off(): void {
        $cm = $this->page(['a.h5p']);
        $this->assertNotEmpty(\grade_item::fetch(['itemmodule' => 'page', 'iteminstance' => $cm->instance]));
        config::save($cm->id, ['embedded' => 0]);
        embedded_sync::settings_changed($cm->id);
        $this->assertFalse(\grade_item::fetch(['itemmodule' => 'page', 'iteminstance' => $cm->instance]));
    }

    /**
     * A lesson has grades of its own, which nothing here may touch.
     */
    public function test_lesson_keeps_its_grades(): void {
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id, 'grade' => 10]);
        $grade = ['userid' => $this->student->id, 'rawgrade' => 7];
        grade_update('mod/lesson', $this->course->id, 'mod', 'lesson', $lesson->id, 0, $grade);
        $own = ['itemmodule' => 'lesson', 'iteminstance' => $lesson->id, 'itemnumber' => 0];
        foreach ([0, 1, 0] as $embedded) {
            config::save($lesson->cmid, ['embedded' => $embedded, 'embeddedmax' => 50]);
            embedded_sync::settings_changed($lesson->cmid);
            $item = \grade_item::fetch($own);
            $this->assertNotEmpty($item);
            $this->assertEquals(10, $item->grademax);
            $this->assertEquals(7, $item->get_grade($this->student->id, false)->rawgrade);
            $items = \grade_item::fetch_all(['itemmodule' => 'lesson', 'iteminstance' => $lesson->id]);
            $this->assertCount(1 + $embedded, $items);
        }
    }

    /**
     * The page cannot open what the person may not open: protected packages, private files and files of other courses.
     */
    public function test_foreign_files(): void {
        global $DB;
        $shielded = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q')]),
            ['shield' => 1]
        );
        $secret = $this->getDataGenerator()->create_course();
        $hidden = $this->getDataGenerator()->create_module('page', ['course' => $secret->id]);
        $path = $this->generator->package($this->generator->question_set([$this->generator->choice('q')]));
        $store = fn($context, $component, $area) => get_file_storage()->create_file_from_pathname(['contextid' => $context->id,
            'component' => $component, 'filearea' => $area, 'itemid' => 0, 'filepath' => '/', 'filename' => 'x.h5p'], $path);
        $store(\context_module::instance($hidden->cmid), 'mod_page', 'content');
        $store(\context_user::instance($this->student->id), 'user', 'private');
        $url = fn($context, $component, $area, $name) => \moodle_url::make_pluginfile_url(
            $context->id,
            $component,
            $area,
            0,
            '/',
            $name
        )->out(false);
        $links = [
            'protected' => $url($shielded->context, 'mod_h5pactivity', 'package', 'test.h5p'),
            'other course' => $url(\context_module::instance($hidden->cmid), 'mod_page', 'content', 'x.h5p'),
            'private' => $url(\context_user::instance($this->student->id), 'user', 'private', 'x.h5p'),
        ];
        $cm = $this->page(['a.h5p']);
        $DB->set_field('page', 'content', implode(' ', array_map(fn($link) => "<iframe src=\"$link\"></iframe>", $links)));
        $this->setUser($this->student);
        foreach ($links as $name => $link) {
            $this->assertNull(embedded_sync::item($cm, $link), $name);
            $this->assertFalse(embedded_sync::store($cm, $link, $this->scored(1, 1))['stored'], $name);
        }
    }

    /**
     * The form of a lesson keeps the grade to pass of the lesson and of the H5P apart.
     */
    public function test_grade_to_pass_of_a_lesson(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id, 'grade' => 100]);
        config::save($lesson->cmid, ['embedded' => 1, 'embeddedmax' => 10]);
        embedded_sync::settings_changed($lesson->cmid);
        $item = fn(int $number) => \grade_item::fetch(['itemmodule' => 'lesson', 'iteminstance' => $lesson->id,
            'itemnumber' => $number]);
        foreach ([0 => 60, 1900 => 5] as $number => $pass) {
            $row = $item($number);
            $row->gradepass = $pass;
            $row->update();
        }
        embedded_sync::remember_grade_item($lesson->cmid);
        foreach ([0, 1900] as $number) {
            $row = $item($number);
            $row->gradepass = 60;
            $row->update();
        }
        embedded_sync::restore_grade_item($lesson->cmid);
        $this->assertEquals([60, 5], [$item(0)->gradepass, $item(1900)->gradepass]);
    }

    /**
     * A reset of the course takes the results and the grade away.
     */
    public function test_reset(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $cm = $this->page(['a.h5p']);
        $this->setUser($this->student);
        embedded_sync::store($cm, $this->url($cm, 'a.h5p'), $this->scored(1, 1));
        $this->setAdminUser();
        $grade = fn() => grade_get_grades($this->course->id, 'mod', 'page', $cm->instance, $this->student->id)
            ->items[0]->grades[$this->student->id]->grade;
        $this->assertEquals(50, $grade());
        reset_course_userdata((object) ['id' => $this->course->id, 'reset_h5pactivity' => 1]);
        $this->assertNull($grade());
        $this->assertSame(0, $DB->count_records('local_icpro_embedded'));
    }
}
