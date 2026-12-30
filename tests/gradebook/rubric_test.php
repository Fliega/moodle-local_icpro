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
use local_icpro\local\session;
use local_icpro\local\submission_service;

/**
 * Rubrics and manual grades.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\gradebook\rubric
 * @covers \local_icpro\gradebook\rubric_grader
 * @covers \local_icpro\event\answer_graded
 */
final class rubric_test extends \advanced_testcase {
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
     * Rubric from text and back.
     */
    public function test_text(): void {
        $text = "Language | clear = 5 | hard to follow = 0\nnothing useful\nContent | thin = 1 | rich = 10";
        $rubric = rubric::from_text($text);
        $this->assertSame(15, $rubric->max());
        $this->assertSame("Language | hard to follow = 0 | clear = 5\nContent | thin = 1 | rich = 10", $rubric->to_text());
        $this->assertEqualsWithDelta(0.4, $rubric->scaled([1, 0]), 0.0001);
        $this->assertNull($rubric->scaled([1]));
        $this->assertNull($rubric->scaled([1, 7]));
        $this->assertSame($rubric->to_text(), rubric::from_json($rubric->to_json())->to_text());
        $this->assertSame([], rubric::from_json('{"x": [1, null]}')->criteria());
    }

    /**
     * An essay waits for a teacher and changes the grade of the attempt.
     */
    public function test_grading(): void {
        global $DB;
        $essay = $this->generator->part('H5P.Essay', ['taskDescription' => 'Describe a leaf'], 'e');
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q'), $essay]),
            ['shield' => 1, 'manual' => 1, 'rubric' => rubric::from_text('Content | thin = 0 | good = 2 | rich = 4')->to_json()]
        );
        $this->setUser($this->student);
        $config = config::get($cm->id);
        $session = session::open($config, (int) $this->student->id);
        (new submission_service($cm, $config))->submit(
            $session->token,
            'a',
            $this->generator->statements(['q' => '0', 'e' => 'It is <b>green</b>']),
            5
        );
        $grade = function () use ($cm) {
            $grades = grade_get_grades($this->course->id, 'mod', 'h5pactivity', $cm->instance, $this->student->id);
            return $grades->items[0]->grades[$this->student->id]->grade;
        };
        // A waiting essay is no zero, also after Moodle has calculated all grades again.
        $this->assertNull($grade());
        \mod_h5pactivity\local\manager::create_from_coursemodule($cm)->get_grader()->update_grades();
        $this->assertNull($grade());
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($teacher);
        $answers = rubric_grader::answers($cm, false);
        $answer = reset($answers);
        $this->assertSame(['It is <b>green</b>', 'Describe a leaf'], [$answer->response, $answer->prompt]);
        $sink = $this->redirectEvents();
        rubric_grader::grade($cm, (int) $answer->id, [1], null, 'Good start');
        $this->assertCount(1, array_filter($sink->get_events(), fn($event) => $event instanceof \local_icpro\event\answer_graded));
        $attempt = $DB->get_record('h5pactivity_attempts', ['userid' => $this->student->id]);
        $this->assertEquals([3, 5], [$attempt->rawscore, $attempt->maxscore]);
        $this->assertEqualsWithDelta(60, $grade(), 0.01);
        $this->assertSame([], rubric_grader::answers($cm, false));
        $feedback = rubric_grader::feedback_for($cm->id, (int) $this->student->id);
        $this->assertSame('Good start', reset($feedback)->feedback);
    }
}
