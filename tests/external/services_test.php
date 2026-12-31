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

namespace local_icpro\external;

use local_icpro\analytics\spaced_rep;
use local_icpro\local\config;
use local_icpro\local\session;

/**
 * Web services of the player: who may call them, and what they refuse.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\external\base
 * @covers \local_icpro\external\save_state
 * @covers \local_icpro\external\submit_attempt
 * @covers \local_icpro\external\record_events
 * @covers \local_icpro\external\sync_embedded
 * @covers \local_icpro\external\rate_card
 * @covers \local_icpro\analytics\spaced_rep
 * @covers \local_icpro\output\recall_card
 */
final class services_test extends \advanced_testcase {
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
     * Exam with one question.
     *
     * @param array $config
     * @return array Activity and the open session of the learner, who is the current person afterwards.
     */
    private function exam(array $config = []): array {
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q', 'Is p<0.05 small?')]),
            $config + ['shield' => 1]
        );
        $this->setUser($this->student);
        return [$cm, session::open(config::get($cm->id), (int) $this->student->id)];
    }

    /**
     * Code of the error that a call ends with.
     *
     * @param callable $call
     * @return string Empty without an error.
     */
    private function refusal(callable $call): string {
        try {
            $call();
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return '';
    }

    /**
     * Requests that are damaged, too large or belong to somebody else change nothing.
     */
    public function test_refused_requests(): void {
        global $DB;
        [$cm, $session] = $this->exam();
        $state = fn(string $json, string $checksum = '') => fn() => save_state::execute($cm->id, $session->token, $json, $checksum);
        $this->assertSame('', $this->refusal($state('{"0":"a"}', hash('sha256', '{"0":"a"}'))));
        $this->assertSame('error_checksum', $this->refusal($state('{"0":"', hash('sha256', '{"0":"a"}'))));
        $this->assertSame('invalidparameter', $this->refusal($state('{"0":"')));
        $this->assertSame('invalidparameter', $this->refusal($state('[1]')));
        $this->assertSame('error_toolarge', $this->refusal($state(json_encode(['a' => str_repeat('x', session::MAXSTATE)]))));
        $this->assertSame('{"0":"a"}', $DB->get_field('local_icpro_session', 'clientstate', ['id' => $session->id]));

        $statements = json_encode($this->generator->statements(['q' => '0']));
        $hand = fn(string $token, string $json = '') =>
            fn() => submit_attempt::execute($cm->id, $token, 'submission-1', $json ?: $statements, 5);
        $this->assertSame('error_session', $this->refusal($hand('x')));
        $this->assertSame('invalidparameter', $this->refusal($hand($session->token, '{"0":"text"}')));
        $long = json_encode([array_fill(0, 501, new \stdClass())] + ['x' => 1]);
        $this->assertSame('invalidparameter', $this->refusal($hand($session->token, $long)));
        $this->assertSame(0, $DB->count_records('h5pactivity_attempts'));

        // Another learner with the token, a guest, and somebody outside of the course.
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertSame('error_session', $this->refusal($hand($session->token)));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame('requireloginerror', $this->refusal($hand($session->token)));
        $this->setGuestUser();
        $this->assertNotSame('', $this->refusal($hand($session->token)));
        $this->setUser($this->student);
        $answer = submit_attempt::execute($cm->id, $session->token, 'submission-1', $statements, 5);
        $this->assertSame(['stored', 1], [$answer['status'], $answer['raw']]);
        // A late copy of the answers of this window does not come back into the finished attempt.
        $this->assertFalse(save_state::execute($cm->id, $session->token, '{"0":"late"}')['saved']);
    }

    /**
     * An activity without functions of the plugin has no player, so its services are closed.
     */
    public function test_no_player(): void {
        [$cm, $session] = $this->exam();
        config::save($cm->id, ['shield' => 0]);
        $this->assertSame('error_disabled', $this->refusal(fn() => save_state::execute($cm->id, $session->token, '{}')));
        // A protected one stays open when the plugin is switched off during the exam.
        config::save($cm->id, ['shield' => 1]);
        set_config('enabled', 0, 'local_icpro');
        $this->assertTrue(save_state::execute($cm->id, $session->token, '{}')['saved']);
    }

    /**
     * One learner cannot fill the database with events.
     */
    public function test_limits_of_events(): void {
        global $DB;
        [$cm, $session] = $this->exam(['telemetry' => 1]);
        $send = fn(int $count, string $text = '') => record_events::execute($cm->id, $session->token, json_encode(
            array_fill(0, $count, ['type' => 'clicked', 'response' => $text])
        ))['stored'];
        $this->assertSame(1000, $send(1200));
        $this->assertSame(1, $send(1, str_repeat('ä', 5000)));
        $long = $DB->get_field_sql('SELECT MAX(' . $DB->sql_length('response') . ') FROM {local_icpro_telemetry}');
        $this->assertEquals(2000, $long);
        $this->assertSame([1000, 1000, 1000, 999, 0], array_map($send, [1000, 1000, 1000, 1000, 5]));
        $this->assertSame('error_toolarge', $this->refusal(fn() => $send(1, str_repeat('x', 300000))));
        $this->assertSame('error_session', $this->refusal(fn() => record_events::execute($cm->id, 'other', '[]')));
        $this->assertSame(5000, $DB->count_records('local_icpro_telemetry', ['userid' => $this->student->id]));
    }

    /**
     * A result inside of a Page counts for people in the course only.
     */
    public function test_embedded(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        config::save($page->cmid, ['embedded' => 1]);
        $url = (new \moodle_url('/pluginfile.php/1/mod_page/content/0/none.h5p'))->out(false);
        $statement = json_encode([['result' => ['score' => ['raw' => 1, 'max' => 1]]]]);
        $this->setUser($this->student);
        $this->assertFalse(sync_embedded::execute($page->cmid, $url, $statement)['stored']);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame('requireloginerror', $this->refusal(fn() => sync_embedded::execute($page->cmid, $url, $statement)));
    }

    /**
     * Cards of the daily questions, after mistakes in an activity.
     *
     * @param array $config
     * @return \cm_info
     */
    private function mistake(array $config = ['formulas' => 1]): \cm_info {
        set_config('recall', 1, 'local_icpro');
        $this->setAdminUser();
        [$cm, $session] = $this->exam($config + ['shield' => 0]);
        $statements = json_encode($this->generator->statements(['q' => '1']));
        submit_attempt::execute($cm->id, $session->token, 'submission-1', $statements, 5);
        return $cm;
    }

    /**
     * A mistake comes back as a card, for this person only and only while the answer may be known.
     */
    public function test_cards(): void {
        global $DB;
        $cm = $this->mistake();
        $id = (int) $this->student->id;
        $cards = spaced_rep::due($id);
        $this->assertCount(1, $cards);
        $this->assertSame(['Is p<0.05 small?', 'Right'], [$cards[0]->question, $cards[0]->answer]);

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($other);
        $this->assertSame([], spaced_rep::due((int) $other->id));
        $this->assertSame('invalidrecord', $this->refusal(fn() => rate_card::execute((int) $cards[0]->id, 'easy')));
        $this->setUser($this->student);
        $this->assertSame('invalidparameter', $this->refusal(fn() => rate_card::execute((int) $cards[0]->id, 'best')));

        config::save($cm->id, ['shield' => 1]);
        $this->assertSame([], spaced_rep::due($id), 'The teacher protects the answers now.');
        config::save($cm->id, ['reveal' => 1]);
        $this->assertCount(1, spaced_rep::due($id));
        set_coursemodule_visible($cm->id, 0);
        $this->assertSame([], spaced_rep::due($id));
        set_coursemodule_visible($cm->id, 1);
        $this->assertSame(1, rate_card::execute((int) $cards[0]->id, 'good')['days']);
        $this->assertSame([], spaced_rep::due($id));
        $next = $DB->get_field('local_icpro_recall', 'nextreview', ['userid' => $id]);
        $this->assertEquals(usergetmidnight(time()) + DAYSECS, $next);
    }

    /**
     * Protected activities and hidden grades make no cards.
     */
    public function test_no_cards(): void {
        global $DB;
        $this->mistake(['shield' => 1]);
        $this->assertSame(0, $DB->count_records('local_icpro_recall'));
        $this->mistake(['shield' => 1, 'reveal' => 1]);
        $this->assertSame(1, $DB->count_records('local_icpro_recall'));
        set_config('recall', 0, 'local_icpro');
        $this->assertSame('invalidparameter', $this->refusal(fn() => rate_card::execute(1, 'good')));
    }

    /**
     * Hundreds of old cards of a course that is over do not push out the ones of the current course.
     */
    public function test_cards_of_a_finished_course(): void {
        global $DB;
        $this->mistake();
        $card = $DB->get_record('local_icpro_recall', ['userid' => $this->student->id]);
        $this->setAdminUser();
        $over = $this->getDataGenerator()->create_course();
        $old = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $over->id]);
        $rows = [];
        for ($i = 0; $i < 150; $i++) {
            $rows[] = (object) (['id' => null, 'cmid' => $old->cmid, 'courseid' => $over->id, 'itemhash' => sha1("old $i"),
                'nextreview' => 1000 + $i] + (array) $card);
        }
        $DB->insert_records('local_icpro_recall', $rows);
        $this->assertSame([$card->id], array_column(spaced_rep::due((int) $this->student->id), 'id'));
        // Not more than twelve a day.
        $DB->set_field('local_icpro_recall', 'cmid', $card->cmid);
        $DB->set_field('local_icpro_recall', 'courseid', $card->courseid);
        $this->assertCount(spaced_rep::DAILY, spaced_rep::due((int) $this->student->id));
        $DB->set_field_select('local_icpro_recall', 'timereviewed', time(), 'nextreview < 1010');
        $this->assertCount(2, spaced_rep::due((int) $this->student->id));
    }

    /**
     * The block on the Dashboard appears only when there is something to do.
     */
    public function test_block(): void {
        $show = function (): string {
            $page = new \moodle_page();
            $page->set_context(\context_user::instance($this->student->id));
            $page->set_pagelayout('mydashboard');
            $page->set_url('/my/index.php');
            \local_icpro\output\recall_card::add($page);
            $page->blocks->load_blocks();
            $regions = array_map(
                fn($region) => $page->blocks->get_content_for_region($region, $page->get_renderer('core')),
                $page->blocks->get_regions()
            );
            return implode('', array_map(fn($block) => $block->content ?? '', array_merge(...$regions)));
        };
        $this->setUser($this->student);
        $this->assertStringNotContainsString('icpro-deck', $show());
        $this->mistake();
        $this->assertStringContainsString('Is p&lt;0.05 small?', $show());
        $this->setGuestUser();
        $this->assertStringNotContainsString('icpro-deck', $show());
    }
}
