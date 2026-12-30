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
 * Handing in and marking.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\local\submission_service
 * @covers \local_icpro\local\session
 * @covers \local_icpro\local\pool
 * @covers \local_icpro\local\package
 * @covers \local_icpro\shield\server_grader
 * @covers \local_icpro\local\result_listener
 */
final class submission_test extends \advanced_testcase {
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
     * Hand in as the current person.
     *
     * @param \cm_info $cm
     * @param \stdClass $statements
     * @param string $id
     * @return \stdClass
     */
    private function hand_in(\cm_info $cm, \stdClass $statements, string $id = 'first'): \stdClass {
        global $USER;
        $config = config::get($cm->id);
        $session = session::open($config, (int) $USER->id);
        return (new submission_service($cm, $config))->submit($session->token, $id, $statements, 5);
    }

    /**
     * Three questions in one activity.
     *
     * @param array $config
     * @param array $record
     * @return \cm_info
     */
    private function shielded(array $config = [], array $record = []): \cm_info {
        return $this->generator->activity($this->course, $this->generator->question_set([
            $this->generator->choice('q1'), $this->generator->choice('q2'), $this->generator->truefalse('q3'),
        ]), $config + ['shield' => 1], $record);
    }

    /**
     * The server marks, whatever the browser says, and questions left out count as wrong.
     */
    public function test_server_marks(): void {
        global $DB;
        $cm = $this->shielded();
        $this->setUser($this->student);
        $answer = $this->hand_in($cm, $this->generator->statements(['q1' => '0', 'q2' => '1']));
        $this->assertSame(['stored', 1, 3], [$answer->status, $answer->raw, $answer->max]);
        $attempt = $DB->get_record('h5pactivity_attempts', ['h5pactivityid' => $cm->instance]);
        $this->assertEquals([1, 3], [$attempt->rawscore, $attempt->maxscore]);
        $grade = grade_get_grades($this->course->id, 'mod', 'h5pactivity', $cm->instance, $this->student->id);
        $this->assertEqualsWithDelta(33.33, $grade->items[0]->grades[$this->student->id]->grade, 0.01);
        // The report of the activity must not hold the right answers.
        $this->assertFalse(
            $DB->record_exists_select('h5pactivity_attempts_results', $DB->sql_like('correctpattern', '?'), ['%"0"%'])
        );
    }

    /**
     * A repeated request counts once and gets the same answer; a second one is refused.
     */
    public function test_repeated_request(): void {
        global $DB;
        $cm = $this->shielded();
        $this->setUser($this->student);
        $config = config::get($cm->id);
        $session = session::open($config, (int) $this->student->id);
        $service = new submission_service($cm, $config);
        $first = $service->submit($session->token, 'same', $this->generator->statements(['q1' => '0']), 5);
        $second = $service->submit($session->token, 'same', $this->generator->statements(['q1' => '0', 'q2' => '0']), 5);
        $this->assertEquals($first, $second);
        $this->assertSame(1, $DB->count_records('h5pactivity_attempts'));
        $this->expectExceptionMessage(get_string('error_submitted', 'local_icpro'));
        $service->submit($session->token, 'other', $this->generator->statements(['q1' => '0', 'q2' => '0']), 5);
    }

    /**
     * The session of somebody else cannot be used.
     */
    public function test_foreign_token(): void {
        $cm = $this->shielded();
        $config = config::get($cm->id);
        $session = session::open($config, (int) $this->student->id);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectExceptionMessage(get_string('error_session', 'local_icpro'));
        (new submission_service($cm, $config))->submit($session->token, 'x', $this->generator->statements(['q1' => '0']), 5);
    }

    /**
     * Attempts are limited.
     */
    public function test_limit_of_attempts(): void {
        $cm = $this->shielded(['maxattempts' => 1]);
        $this->setUser($this->student);
        $this->assertSame(0, $this->hand_in($cm, $this->generator->statements(['q1' => '0']))->left);
        $this->expectExceptionMessage(get_string('error_noattempts', 'local_icpro'));
        $this->hand_in($cm, $this->generator->statements(['q1' => '0']), 'second');
    }

    /**
     * A teacher tries the activity out without leaving an attempt.
     */
    public function test_preview(): void {
        global $DB;
        $cm = $this->shielded();
        $answer = $this->hand_in($cm, $this->generator->statements(['q1' => '0', 'q2' => '0', 'q3' => 'true']));
        $this->assertSame(['preview', 3], [$answer->status, $answer->raw]);
        $this->assertSame(0, $DB->count_records('h5pactivity_attempts'));
    }

    /**
     * Points stay secret while the grade is hidden.
     */
    public function test_hidden_grade(): void {
        $cm = $this->shielded();
        $where = ['itemmodule' => 'h5pactivity', 'iteminstance' => $cm->instance, 'courseid' => $this->course->id];
        \grade_item::fetch($where)->set_hidden(1);
        $this->setUser($this->student);
        $answer = $this->hand_in($cm, $this->generator->statements(['q1' => '0']));
        $this->assertSame(['hidden', 0, 0], [$answer->status, $answer->raw, $answer->max]);
    }

    /**
     * Every learner gets own numbers, and the server marks with them.
     */
    public function test_formulas(): void {
        $question = $this->generator->part('H5P.Blanks', ['questions' => ['{{a = rand(1, 100000)}} plus 1 is *{{a + 1}}*']], 'f');
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$question]),
            ['shield' => 1, 'formulas' => 1]
        );
        $config = config::get($cm->id);
        $this->setUser($this->student);
        $session = session::open($config, (int) $this->student->id);
        $content = session::content($config, $session, 0);
        preg_match('/^(\d+) plus/', $content->params->questions[0]->params->questions[0], $match);
        $answer = $this->hand_in($cm, $this->generator->statements(['f' => (string) ($match[1] + 1)]));
        $this->assertSame([1, 1], [$answer->raw, $answer->max]);
    }

    /**
     * Questions from a pool count the same, whatever points they give.
     */
    public function test_pool(): void {
        $context = \context_course::instance($this->course->id);
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $params = $i % 2 ? $this->generator->question_set([$this->generator->choice('a'), $this->generator->choice('b')])
                : $this->generator->question_set([$this->generator->choice('a')]);
            $ids[] = $this->generator->bank_item($context, $params, "Item $i");
        }
        $cm = $this->shielded(['poolmode' => config::POOL_CHOSEN, 'poolcount' => 4]);
        pool::choose($cm->id, $ids);
        $this->setUser($this->student);
        $session = session::open(config::get($cm->id), (int) $this->student->id);
        $this->assertCount(4, array_unique(array_column($session->items, 'id')));
        $statements = new \stdClass();
        foreach ([0, 1, 2] as $number) {
            $statements->$number = $this->generator->statements(['a' => '0', 'b' => '0'])->{0};
        }
        $answer = $this->hand_in($cm, $statements);
        $this->assertSame([75, 100], [$answer->raw, $answer->max]);
    }

    /**
     * A changed package begins a new session.
     */
    public function test_changed_package(): void {
        $cm = $this->shielded();
        $config = config::get($cm->id);
        $first = session::open($config, (int) $this->student->id);
        $this->assertSame($first->id, session::open($config, (int) $this->student->id)->id);
        \local_icpro\studio\package_store::replace('a' . $cm->id, $this->generator->package(
            $this->generator->question_set([$this->generator->choice('new')])
        ));
        $second = session::open($config, (int) $this->student->id);
        $this->assertNotSame($first->id, $second->id);
    }

    /**
     * Only the newest window saves the answers. The older one is told so and can still hand in.
     */
    public function test_two_windows(): void {
        global $DB;
        $cm = $this->shielded();
        $this->setUser($this->student);
        $session = session::open(config::get($cm->id), (int) $this->student->id);
        $older = session::new_page($session);
        $newer = session::new_page($session);
        $save = fn(string $state, string $page) => \local_icpro\external\save_state::execute(
            (int) $cm->id,
            $session->token,
            $state,
            '',
            $page
        )['saved'];
        $this->assertTrue($save('{"0":"new"}', $newer));
        $this->assertFalse($save('{"0":"old"}', $older));
        $this->assertSame('{"0":"new"}', $DB->get_field('local_icpro_session', 'clientstate', ['id' => $session->id]));
        $this->assertSame($session->id, session::by_token((int) $cm->id, $session->token)->id);
    }
}
