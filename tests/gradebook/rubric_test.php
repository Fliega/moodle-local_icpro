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
use local_icpro\local\milestones;
use local_icpro\local\session;
use local_icpro\local\submission_service;

/**
 * Rubrics and manual grades.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\gradebook\rubric
 * @covers \local_icpro\gradebook\rubric_grader
 * @covers \local_icpro\gradebook\recordings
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
        $this->assertSame('p<0.05 | wrong = 0 | right & clear = 2', rubric::from_text("p<0.05|wrong=0|right & clear=2")->to_text());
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
        $essay = fn(float $share) => milestones::has_reached($cm->id, (int) $this->student->id, 'e', $share, 0);
        $this->assertFalse($essay(0.1));
        rubric_grader::grade($cm, (int) $answer->id, [1], null, 'Good, but p<0.05 is wrong');
        // Access that waits for the essay opens with its grade.
        $this->assertTrue($essay(0.5));
        $this->assertFalse($essay(0.6));
        $this->assertCount(1, array_filter($sink->get_events(), fn($event) => $event instanceof \local_icpro\event\answer_graded));
        $attempt = $DB->get_record('h5pactivity_attempts', ['userid' => $this->student->id]);
        $this->assertEquals([3, 5], [$attempt->rawscore, $attempt->maxscore]);
        $this->assertEqualsWithDelta(60, $grade(), 0.01);
        $this->assertSame([], rubric_grader::answers($cm, false));
        $feedback = rubric_grader::feedback_for($cm->id, (int) $this->student->id);
        $this->assertSame('Good, but p<0.05 is wrong', reset($feedback)->feedback);
        // The learner reads it in the own grade report, and an empty one goes away again.
        $published = fn() => grade_get_grades($this->course->id, 'mod', 'h5pactivity', $cm->instance, $this->student->id)
            ->items[0]->grades[$this->student->id];
        $this->assertSame('Good, but p<0.05 is wrong', $published()->feedback);
        $this->assertStringContainsString('p&lt;0.05', $published()->str_feedback);
        rubric_grader::grade($cm, (int) $answer->id, [2], null, '');
        $this->assertSame('', (string) $published()->feedback);
        $this->assertEqualsWithDelta(100, $grade(), 0.01);
    }

    /**
     * Two attempts in one open page: each keeps its own marks.
     */
    public function test_second_attempt_of_a_session(): void {
        global $DB;
        $essay = $this->generator->part('H5P.Essay', ['taskDescription' => 'Describe a leaf'], 'e');
        $set = $this->generator->question_set([$this->generator->choice('q'), $essay]);
        $cm = $this->generator->activity($this->course, $set, ['manual' => 1, 'formulas' => 1]);
        $this->setUser($this->student);
        $config = config::get($cm->id);
        $service = new submission_service($cm, $config);
        $token = session::open($config, (int) $this->student->id)->token;
        $service->submit($token, 'a', $this->generator->statements(['q' => '0', 'e' => 'First']), 5);
        // As if the teacher had switched on the grading in between.
        $DB->set_field('local_icpro_session', 'state', session::OPEN);
        $service->submit($token, 'b', $this->generator->statements(['q' => '1', 'e' => 'Second']), 5);
        $this->setAdminUser();
        foreach (rubric_grader::answers($cm, false) as $answer) {
            rubric_grader::grade($cm, (int) $answer->id, [], 100, '');
        }
        $points = $DB->get_fieldset_sql('SELECT rawscore FROM {h5pactivity_attempts} ORDER BY attempt');
        $this->assertEquals(1, $points[0] - $points[1]);
    }

    /**
     * Only recorders of the activity take recordings, and forgotten ones go away.
     */
    public function test_recordings(): void {
        global $DB;
        $recorder = $this->generator->part('H5P.AudioRecorder', ['title' => 'Speak'], 'r');
        $set = $this->generator->question_set([$this->generator->choice('q'), $recorder]);
        $config = config::get($this->generator->activity($this->course, $set, ['manual' => 1])->id);
        $session = session::open($config, (int) $this->student->id);
        $this->assertSame('r', recordings::part($config, $session, 0, 'r'));
        foreach ([[0, 'q'], [0, 'made-up'], [1, 'r']] as [$number, $part]) {
            try {
                recordings::part($config, $session, $number, $part);
                $this->fail('A recording for ' . $part . ' was taken');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_item', $e->errorcode);
            }
        }
        // A recorder without anything around it has no id, and handing in does not need a statement.
        $alone = $this->generator->activity($this->course, ['title' => 'Speak'], ['manual' => 1], [], 'H5P.AudioRecorder');
        $this->setUser($this->student);
        $config = config::get($alone->id);
        $open = session::open($config, (int) $this->student->id);
        $row = rubric_grader::row_for_recording($open, recordings::part($config, $open, 0, ''));
        $answer = (new submission_service($alone, $config))->submit($open->token, 'a', (object) [], 5);
        $this->assertSame(['stored', 1], [$answer->status, $answer->waiting]);
        $this->setAdminUser();
        $this->assertSame([$row], array_keys(rubric_grader::answers($alone, false)));

        $id = rubric_grader::row_for_recording($session, 'r');
        $DB->set_field('local_icpro_submission', 'timecreated', 1, ['id' => $id]);
        \local_icpro\local\user_data::clean_up(0);
        $this->assertTrue($DB->record_exists('local_icpro_submission', ['id' => $id]));
        $DB->delete_records('local_icpro_session', ['id' => $session->id]);
        \local_icpro\local\user_data::clean_up(0);
        $this->assertFalse($DB->record_exists('local_icpro_submission', ['id' => $id]));
    }

    /**
     * In separate groups a teacher grades the own group only, and nobody grades with values that are not in the rubric.
     */
    public function test_refused_grades(): void {
        global $DB;
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->part('H5P.Essay', ['taskDescription' => 'Leaf'], 'e')]),
            ['manual' => 1, 'rubric' => rubric::from_text('Content | thin = 0 | rich = 4')->to_json()],
            ['groupmode' => SEPARATEGROUPS]
        );
        $config = config::get($cm->id);
        $this->setUser($this->student);
        $token = session::open($config, (int) $this->student->id)->token;
        (new submission_service($cm, $config))->submit($token, 'a', $this->generator->statements(['e' => 'Green']), 5);
        $id = (int) $DB->get_field('local_icpro_submission', 'id', ['cmid' => $cm->id]);
        $refused = function (array $levels) use ($cm, $id): string {
            try {
                rubric_grader::grade($cm, $id, $levels, 100, 'x');
            } catch (\moodle_exception $e) {
                return $e->errorcode;
            }
            return '';
        };
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($teacher);
        $this->assertSame('error_answer', $refused([1]));
        $this->assertSame(0, rubric_grader::count_answers($cm, false));
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        foreach ([$teacher, $this->student] as $person) {
            groups_add_member($group, $person);
        }
        $this->assertSame(1, rubric_grader::count_answers($cm, false));
        foreach ([[], [2], [-1], ['x' => 'y']] as $levels) {
            $this->assertSame('error_rubric', $refused($levels), json_encode($levels));
        }
        $this->assertSame(1, rubric_grader::count_answers($cm, false));
        $this->assertSame('', $refused([1]));
        $this->assertSame([0, 1], [rubric_grader::count_answers($cm, false), rubric_grader::count_answers($cm, true)]);
    }

    /**
     * Uploads that are no recording of an open attempt are refused.
     */
    public function test_refused_uploads(): void {
        $recorder = $this->generator->part('H5P.AudioRecorder', ['title' => 'Speak'], 'r');
        $cm = $this->generator->activity($this->course, $this->generator->question_set([$recorder]), ['manual' => 1]);
        $path = make_request_directory() . '/a.wav';
        file_put_contents($path, 'RIFF0000WAVE');
        $store = function (string $token, array $file) use ($cm): string {
            try {
                recordings::store($cm, $token, 0, 'r', $file);
            } catch (\moodle_exception $e) {
                return $e->errorcode;
            }
            return '';
        };
        $this->setUser($this->student);
        $token = session::open(config::get($cm->id), (int) $this->student->id)->token;
        $file = ['error' => UPLOAD_ERR_OK, 'tmp_name' => $path, 'size' => 12];
        $this->assertSame('error_session', $store('foreign', $file));
        $this->assertSame('error_upload', $store($token, []));
        $this->assertSame('error_upload', $store($token, $file), 'A path of the server is no upload.');
        (new submission_service($cm, config::get($cm->id)))->submit($token, 'a', (object) [], 5);
        $this->assertSame('error_submitted', $store($token, $file));
        config::save($cm->id, ['manual' => 0, 'shield' => 1]);
        $this->assertSame('error_disabled', $store($token, $file));
    }

    /**
     * A recording is only heard by the person who made it and by teachers of the group.
     */
    public function test_who_hears_a_recording(): void {
        $data = $this->getDataGenerator();
        $this->course->groupmode = SEPARATEGROUPS;
        $this->course->groupmodeforce = 1;
        update_course($this->course);
        $recorder = $this->generator->part('H5P.AudioRecorder', ['title' => 'Speak'], 'r');
        $cm = $this->generator->activity($this->course, $this->generator->question_set([$recorder]), ['manual' => 1]);
        $session = session::open(config::get($cm->id), (int) $this->student->id);
        $id = rubric_grader::row_for_recording($session, 'r');
        get_file_storage()->create_file_from_string(['contextid' => $cm->context->id, 'component' => 'local_icpro',
            'filearea' => 'recording', 'itemid' => $id, 'filepath' => '/', 'filename' => 'speech.webm'], 'my voice');
        $people = [
            'fellow' => $data->create_and_enrol($this->course, 'student'),
            'tutor' => $data->create_and_enrol($this->course, 'teacher'),
            'other tutor' => $data->create_and_enrol($this->course, 'teacher'),
            'self' => $this->student,
        ];
        foreach (['tutor' => 'A', 'other tutor' => 'B'] as $who => $name) {
            $group = $data->create_group(['courseid' => $this->course->id, 'name' => $name]);
            $data->create_group_member(['groupid' => $group->id, 'userid' => $people[$who]->id]);
            if ($name === 'A') {
                $data->create_group_member(['groupid' => $group->id, 'userid' => $this->student->id]);
            }
        }
        $heard = [];
        foreach ($people as $who => $person) {
            $this->setUser($person);
            $module = get_fast_modinfo($this->course->id)->get_cm($cm->id);
            $heard[$who] = recordings::find($module, $id, 'speech.webm')?->get_content() === 'my voice';
        }
        $this->assertSame(['fellow' => false, 'tutor' => true, 'other tutor' => false, 'self' => true], $heard);
        // The number does not work with another activity, or without the name of the file.
        $other = $this->generator->activity($this->course, $this->generator->question_set([$recorder]), ['manual' => 1]);
        $this->assertNull(recordings::find($other, $id, 'speech.webm'));
        $this->assertNull(recordings::find($cm, $id, '.'));
    }
}
