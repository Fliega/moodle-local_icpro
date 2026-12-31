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

namespace local_icpro\live;

/**
 * Live rounds.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\live\session_manager
 * @covers \local_icpro\live\question_source
 * @covers \local_icpro\external\live_state
 * @covers \local_icpro\external\live_answer
 * @covers \local_icpro\external\live_control
 */
final class session_manager_test extends \advanced_testcase {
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
     * Start a round with two questions.
     *
     * @return \stdClass
     */
    private function start(): \stdClass {
        $cm = $this->generator->activity($this->course, $this->generator->question_set([
            $this->generator->choice('q1', 'A < B & C?', ['Right', 'p<0.05']), $this->generator->truefalse('q2'),
        ]));
        return session_manager::create($cm, 20);
    }

    /**
     * A whole round.
     */
    public function test_round(): void {
        $live = $this->start();
        $this->assertSame($live->id, session_manager::by_pin($live->pin)->id);
        $second = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        session_manager::join($live, (int) $this->student->id, 'Ada');
        session_manager::join($live, (int) $second->id, ' ada ');
        $this->assertSame(['Ada', 'ada 2'], array_column(session_manager::host_state($live)['ranking'], 'name'));

        $live = session_manager::control($live, 'next');
        $state = session_manager::public_state($live);
        $this->assertSame('A < B & C?', $state['text']);
        $this->assertSame(['Right', 'p<0.05'], $state['options']);
        $this->assertSame([], $state['correct']);
        $this->assertTrue(session_manager::answer($live, (int) $this->student->id, 0, [0]));
        $this->assertFalse(session_manager::answer($live, (int) $this->student->id, 0, [1]), 'The first answer counts.');
        $this->assertFalse(session_manager::answer($live, (int) $second->id, 1, [0]), 'Answer for another question.');
        $this->assertTrue(session_manager::answer($live, (int) $second->id, 0, [1]));
        $this->assertSame([], session_manager::host_state($live)['votes']);
        $this->assertSame(0, session_manager::player_state($live, (int) $this->student->id)['points']);

        $live = session_manager::control($live, 'reveal');
        $this->assertSame([0], session_manager::public_state($live)['correct']);
        $this->assertSame([1, 1], session_manager::host_state($live)['votes']);
        $this->assertFalse(session_manager::answer($live, (int) $second->id, 0, [0]));
        $this->assertSame(1, session_manager::player_state($live, (int) $this->student->id)['rank']);
        $this->assertSame(2, session_manager::player_state($live, (int) $second->id)['rank']);
        $live = session_manager::control(session_manager::control($live, 'next'), 'reveal');
        $this->assertSame(session_manager::PODIUM, session_manager::control($live, 'next')->state);
        session_manager::end($live->id);
        $this->assertNull(session_manager::by_pin($live->pin));
    }

    /**
     * Quick answers give more points.
     */
    public function test_points(): void {
        $this->assertSame([1000, 750, 500, 500], array_map(fn($time) => session_manager::points($time, 20), [0, 10, 20, 25]));
    }

    /**
     * Only people in the round get the question, and only the host controls it.
     */
    public function test_services(): void {
        $live = $this->start();
        \local_icpro\external\live_control::execute($live->id, 'next');
        $this->setUser($this->student);
        $state = \core_external\external_api::clean_returnvalue(
            \local_icpro\external\live_state::execute_returns(),
            \local_icpro\external\live_state::execute($live->id)
        );
        $this->assertSame(['', [], false], [$state['text'], $state['options'], $state['joined']]);
        session_manager::join($live, (int) $this->student->id, 'Ada');
        $this->assertSame('A < B & C?', \local_icpro\external\live_state::execute($live->id)['text']);
        $this->assertTrue(\local_icpro\external\live_answer::execute($live->id, 0, '0')['accepted']);
        $this->expectException(\required_capability_exception::class);
        \local_icpro\external\live_control::execute($live->id, 'next');
    }

    /**
     * Two teachers have rounds of their own, a new round ends the old one of the same teacher.
     */
    public function test_two_hosts(): void {
        $first = $this->start();
        [, $cm] = get_course_and_cm_from_cmid($first->cmid);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $second = session_manager::create($cm, 1);
        $this->assertSame(5, $second->seconds, 'Nobody can read a question in one second.');
        $this->assertNotSame($first->pin, $second->pin);
        $this->assertSame($first->id, session_manager::by_pin($first->pin)->id);
        foreach (['live_control' => [$first->id, 'end'], 'live_state' => [$first->id, true]] as $service => $arguments) {
            try {
                ('\\local_icpro\\external\\' . $service)::execute(...$arguments);
                $this->fail("$service took somebody else for the host.");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_livehost', $e->errorcode);
            }
        }
        $third = session_manager::create($cm, 20);
        $this->assertNull(session_manager::by_pin($second->pin));
        $this->assertSame(session_manager::ENDED, session_manager::control(session_manager::get($second->id), 'next')->state);
        $this->assertSame($third->id, session_manager::by_pin($third->pin)->id);
    }

    /**
     * Answers after the end of the time, from outside, of removed people and without a known option count nothing.
     */
    public function test_answers_that_do_not_count(): void {
        global $DB;
        $live = $this->start();
        $id = (int) $this->student->id;
        session_manager::join($live, $id, " Ada\n Lovelace, Countess of L ");
        session_manager::join($live, $id, 'Other name');
        $player = $DB->get_record('local_icpro_live_player', ['liveid' => $live->id], '*', MUST_EXIST);
        $this->assertSame('Ada Lovelace, Counte', $player->nickname);
        $this->assertFalse(session_manager::answer($live, $id, 0, [0]), 'Nothing was asked yet.');
        $live = session_manager::control($live, 'next');
        $this->assertSame($live, session_manager::control($live, 'next'), 'A double click does not leave out a question.');
        $this->assertFalse(session_manager::answer($live, $id, 0, [7]));
        $this->assertFalse(session_manager::answer($live, 1, 0, [0]));
        $late = clone $live;
        $late->begun -= 22;
        $this->assertFalse(session_manager::answer($late, $id, 0, [0]));
        $this->assertSame(0, session_manager::public_state($late)['left']);
        $this->assertTrue(session_manager::answer($live, $id, 0, [0, 0, 9]));
        session_manager::remove_player($this->start(), (int) $player->id);
        $this->assertSame(1, session_manager::host_state($live)['players'], 'Not a player of that round.');
        session_manager::remove_player($live, (int) $player->id);
        $this->assertSame([0, 0], [session_manager::host_state($live)['players'], session_manager::host_state($live)['answered']]);
        $this->assertFalse(session_manager::player_state($live, $id)['joined']);
        $this->expectExceptionMessage(get_string('error_nickname', 'local_icpro'));
        session_manager::join($live, $id, " \n ");
    }

    /**
     * A round that nobody ended closes after four hours, with its PIN.
     */
    public function test_forgotten_round(): void {
        global $DB;
        $live = $this->start();
        $DB->set_field('local_icpro_live', 'timecreated', time() - 5 * HOURSECS, ['id' => $live->id]);
        $this->assertNull(session_manager::by_pin($live->pin));
        session_manager::end_forgotten();
        $this->assertSame(session_manager::ENDED, session_manager::get($live->id)->state);
    }

    /**
     * An activity without questions that fit has no round.
     */
    public function test_no_questions(): void {
        $essay = $this->generator->part('H5P.Essay', ['taskDescription' => 'Leaf'], 'e');
        $cm = $this->generator->activity($this->course, $this->generator->question_set([$essay]));
        $this->expectExceptionMessage(get_string('error_livequestions', 'local_icpro'));
        session_manager::create($cm, 20);
    }
}
