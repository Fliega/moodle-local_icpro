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
 * What the page of the player gives to a browser.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\local\activity_player
 * @covers \local_icpro\local\base_player
 * @covers \local_icpro\output\h5p_renderer
 * @covers \local_icpro\local\player_renderer_factory
 * @covers \local_icpro\local\lockdown
 * @covers \local_icpro\external\verify_seb
 */
final class activity_player_test extends \advanced_testcase {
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
     * Activity with the sample question of core, whose right answer is "Correct one".
     *
     * @param array $config
     * @return \cm_info
     */
    private function sample(array $config): \cm_info {
        global $CFG;
        $activity = $this->getDataGenerator()->create_module('h5pactivity', ['course' => $this->course->id,
            'name' => 'Leaves & <b>p<0.05</b>',
            'packagefilepath' => $CFG->dirroot . '/h5p/tests/fixtures/multiple-choice-2-6.h5p']);
        config::save($activity->cmid, $config);
        return get_fast_modinfo($this->course->id)->get_cm($activity->cmid);
    }

    /**
     * The page as a browser gets it.
     *
     * @param \cm_info $cm
     * @return \stdClass With html (body), all (head and body) and settings (for the script).
     */
    private function open(\cm_info $cm): \stdClass {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/local/icpro/player.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, get_course($cm->course));
        // The login has used the theme before the player begins.
        $PAGE->get_renderer('core');
        player_renderer_factory::install($PAGE);
        $output = $PAGE->get_renderer('core');
        $html = (new activity_player($cm))->render($output);
        $all = $html . $PAGE->requires->get_head_code($PAGE, $output) . $PAGE->requires->get_end_code();
        preg_match('~<script type="application/json"[^>]*>(.*?)</script>~s', $html, $match);
        return (object) ['html' => $html, 'all' => stripslashes($all), 'settings' => json_decode($match[1] ?? 'null')];
    }

    /**
     * No right answer, tip or feedback in the page of an exam, and no way to the package.
     */
    public function test_exam_page_holds_no_answers(): void {
        $cm = $this->sample([]);
        config::save($cm->id, ['telemetry' => 1]);
        $this->setUser($this->student);
        $open = $this->open($cm);
        $marks = function (string $all): array {
            preg_match_all('/"correct":(true|false)/', $all, $matches);
            return $matches[1];
        };
        $this->assertSame(['true', 'false'], $marks($open->all), 'Without protection the page looks as usual.');

        config::save($cm->id, ['shield' => 1]);
        $exam = $this->open($cm);
        $this->assertStringContainsString('Correct one', $exam->all);
        // Both options carry the same mark, else H5P would refuse the question.
        $this->assertSame(['true', 'true'], $marks($exam->all));
        $this->assertStringNotContainsString('.h5p"', $exam->all);
        $this->assertTrue($exam->settings->single);
        $this->assertSame([0, 'activity'], [$exam->settings->lockdown, $exam->settings->mode]);
    }

    /**
     * The page tells how old the saved answers are and which window saved them.
     */
    public function test_age_of_the_saved_answers(): void {
        global $DB;
        $cm = $this->sample(['shield' => 1]);
        $this->setUser($this->student);
        $first = $this->open($cm)->settings;
        $this->assertNull($first->stateage);
        $this->assertSame('', $first->before);
        \local_icpro\external\save_state::execute($cm->id, $first->token, '{"0":"</script>p<0.05 & \u00e4"}', '', $first->page);
        $DB->set_field('local_icpro_session', 'timemodified', time() - 50, ['token' => $first->token]);
        $second = $this->open($cm);
        $this->assertSame($first->token, $second->settings->token);
        $this->assertSame($first->page, $second->settings->before);
        $this->assertNotSame($first->page, $second->settings->page);
        $this->assertEqualsWithDelta(50, $second->settings->stateage, 5);
        $this->assertSame('</script>p<0.05 & ä', $second->settings->state->{0});
        $this->assertSame(0, substr_count($second->html, '</script>p<0.05'));
    }

    /**
     * Messages in place of the questions: no attempts left, a guest, another browser than Safe Exam Browser.
     */
    public function test_messages(): void {
        global $DB, $USER;
        $cm = $this->sample(['shield' => 1, 'maxattempts' => 1]);
        $DB->insert_record('h5pactivity_attempts', (object) ['h5pactivityid' => $cm->instance, 'userid' => $this->student->id,
            'timecreated' => 1, 'timemodified' => 1, 'attempt' => 1, 'rawscore' => 0, 'maxscore' => 1, 'scaled' => 0]);
        $this->setUser($this->student);
        $this->assertStringContainsString(get_string('noattempts', 'local_icpro'), $this->open($cm)->html);

        $key = str_repeat('a1', 32);
        config::save($cm->id, ['maxattempts' => 0, 'lockdown' => config::LOCKDOWN_SEB, 'sebkeys' => $key]);
        $closed = $this->open($cm);
        $this->assertStringNotContainsString('Correct one', $closed->all);
        $this->assertStringContainsString(s(get_string('needseb', 'local_icpro')), $closed->html);
        $this->assertSame(0, $DB->count_records('local_icpro_session', ['userid' => $USER->id]));

        // Services are closed too, until the browser has shown its key.
        try {
            \local_icpro\external\save_state::execute($cm->id, 'x', '{}');
            $this->fail('Open without the browser.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_seb', $e->errorcode);
        }
        $url = (new \moodle_url('/local/icpro/player.php', ['id' => $cm->id]))->out(false);
        $verify = fn(string $url, string $hash) => \local_icpro\external\verify_seb::execute($cm->id, $url, $hash)['allowed'];
        $this->assertFalse($verify($url, hash('sha256', $url . 'other')));
        $this->assertFalse($verify('https://example.org/', hash('sha256', 'https://example.org/' . $key)));
        $this->assertTrue($verify($url, strtoupper(hash('sha256', $url . $key))));
        $this->assertStringContainsString('Correct one', $this->open($cm)->all);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertStringNotContainsString('Correct one', $this->open($cm)->all);
    }

    /**
     * A teacher tries an exam out: no lock, and a note that nothing counts.
     */
    public function test_preview(): void {
        $cm = $this->sample(['shield' => 1, 'lockdown' => config::LOCKDOWN_SEB, 'sebkeys' => str_repeat('ab', 32)]);
        $page = $this->open($cm);
        $this->assertSame(0, $page->settings->lockdown);
        $this->assertStringContainsString(get_string('previewbadge', 'local_icpro'), $page->html);
        // The page of a teacher is protected too: somebody else may look at the screen.
        $this->assertStringNotContainsString('"correct":false', $page->all);
    }
}
