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

namespace local_icpro\analytics;

use local_icpro\local\config;
use local_icpro\local\milestones;
use local_icpro\local\session;

/**
 * Heatmap, replay, events and repetition.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\analytics\heatmap_engine
 * @covers \local_icpro\analytics\replay
 * @covers \local_icpro\analytics\telemetry
 * @covers \local_icpro\analytics\spaced_rep
 * @covers \local_icpro\local\milestones
 */
final class analytics_test extends \advanced_testcase {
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
     * Views, repeated views and the place where somebody left.
     */
    public function test_heatmap(): void {
        $event = fn(int $userid, string $verb, int $time, string $response = '') => (object) ['userid' => $userid, 'verb' => $verb,
            'mediatime' => $time, 'response' => $response];
        $map = heatmap_engine::summarise([
            1 => [$event(1, 'played', 0), $event(1, 'seeked', 5, '20'), $event(1, 'paused', 10), $event(1, 'played', 90),
                $event(1, 'ended', 100)],
            2 => [$event(2, 'played', 0), $event(2, 'paused', 30)],
        ]);
        $this->assertSame([100, 2], [$map['length'], $map['viewers']]);
        $at = fn(int $second) => current(array_filter($map['bars'], fn($bar) => $bar['from'] <= $second && $bar['to'] >= $second));
        $this->assertSame([3, 1], [$at(6)['views'], $at(6)['again']]);
        $this->assertSame([1, 1], [$at(30)['views'], $at(30)['left']]);
        $this->assertSame(0, $at(50)['views']);
        $this->assertSame(0, $at(100)['left']);
        $this->assertLessThanOrEqual(60, count($map['bars']));
    }

    /**
     * Events are cleaned, and only known ones are stored.
     */
    public function test_events_and_replay(): void {
        global $DB;
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q')]),
            ['telemetry' => 1, 'lockdown' => 1]
        );
        $config = config::get($cm->id);
        $session = session::open($config, (int) $this->student->id);
        $DB->set_field('local_icpro_session', 'timecreated', time() - 100, ['id' => $session->id]);
        $session = session::by_id($cm->id, $session->id);
        $events = [['type' => 'opened', 'age' => 90], ['type' => 'tabhidden', 'age' => 50, 'duration' => 8],
            ['type' => 'answered', 'subcontent' => 'q', 'response' => '1', 'raw' => 0, 'max' => 1, 'age' => 20],
            ['type' => 'hacked'], ['type' => ['x']], ['type' => 'played', 'time' => 'NaN', 'age' => -5000]];
        $this->assertSame(4, telemetry::record($config, $session, json_decode(json_encode($events))));
        $steps = replay::steps($cm, $session->id)['steps'];
        $this->assertSame(['learning', 'incident', 'learning', 'learning'], array_column($steps, 'kind'));
        $this->assertSame('0 / 1', $steps[2]['score']);
        $this->assertStringContainsString('Which one?', $steps[2]['part']);
        [$rows, $total] = replay::sessions($cm, 0);
        $this->assertSame(1, $total);
        $this->assertEquals(1, reset($rows)->incidents);
    }

    /**
     * A question counts as soon as it was answered, with the marks of the server.
     */
    public function test_checkpoint(): void {
        $student = (int) $this->student->id;
        $questions = [$this->generator->choice('q'), $this->generator->truefalse('t')];
        $cm = $this->generator->activity($this->course, $this->generator->question_set($questions), ['formulas' => 1]);
        $config = config::get($cm->id);
        $session = session::open($config, $student);
        $answer = fn(string $id, $response) => (object) ['type' => 'answered', 'subcontent' => $id, 'response' => $response,
            'raw' => 1, 'max' => 1];
        telemetry::record($config, $session, [$answer('t', 'false'), $answer('q', ['x']), $answer('other', '1')]);
        $this->assertFalse(milestones::has_reached($cm->id, $student, 't', 0.5, 0));
        telemetry::record($config, $session, [$answer('t', 'true')]);
        $this->assertTrue(milestones::has_reached($cm->id, $student, 't', 1, 0));
        $this->assertFalse(milestones::has_reached($cm->id, $student, 'q', 0, 0));

        // In an exam, nothing counts before it was handed in.
        $cm = $this->generator->activity($this->course, $this->generator->question_set($questions), ['shield' => 1]);
        $config = config::get($cm->id);
        telemetry::record($config, session::open($config, $student), [$answer('t', 'true')]);
        $this->assertFalse(milestones::has_reached($cm->id, $student, 't', 0, 0));
    }

    /**
     * Nobody can have watched more than time allows.
     */
    public function test_watched_share_is_limited(): void {
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q')]),
            ['telemetry' => 1]
        );
        $config = config::get($cm->id);
        $session = session::open($config, (int) $this->student->id);
        telemetry::record($config, $session, [(object) ['type' => 'watched', 'time' => 1000, 'max' => 1000]]);
        $this->assertFalse(milestones::has_reached($cm->id, (int) $this->student->id, '', 0, 0.5));
    }

    /**
     * Intervals grow with good answers and begin again after a bad one.
     */
    public function test_sm2(): void {
        [$easiness, $repetitions, $interval] = spaced_rep::next(2.5, 0, 0, 4);
        $this->assertSame([1, 1], [$repetitions, $interval]);
        [$easiness, $repetitions, $interval] = spaced_rep::next($easiness, $repetitions, $interval, 4);
        $this->assertSame([2, 6], [$repetitions, $interval]);
        [$easiness, $repetitions, $interval] = spaced_rep::next($easiness, $repetitions, $interval, 5);
        $this->assertGreaterThan(12, $interval);
        [$easiness, $repetitions, $interval] = spaced_rep::next($easiness, $repetitions, $interval, 1);
        $this->assertSame([0, 1], [$repetitions, $interval]);
        $this->assertGreaterThanOrEqual(1.3, spaced_rep::next(1.3, 0, 0, 1)[0]);
    }
}
