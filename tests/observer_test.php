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

namespace local_icpro;

use local_icpro\local\config;
use local_icpro\local\milestones;
use local_icpro\local\session;

/**
 * What the plugin does when something happens in other parts of Moodle.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\observer
 * @covers \local_icpro\hook_callbacks
 * @covers \local_icpro\local\navigation
 * @covers \local_icpro\local\milestones
 * @covers \local_icpro\local\user_data
 * @covers \local_icpro\task\clean_up
 * @covers \local_icpro\local\package
 */
final class observer_test extends \advanced_testcase {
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
     * Activity with two questions.
     *
     * @param array $config
     * @return \cm_info
     */
    private function activity(array $config = []): \cm_info {
        return $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q'), $this->generator->truefalse('t')]),
            $config
        );
    }

    /**
     * An activity in the player of Moodle: results count for access and for the daily questions, attempts of an exam do not.
     */
    public function test_result_of_the_player_of_moodle(): void {
        global $DB;
        set_config('recall', 1, 'local_icpro');
        $cm = $this->activity();
        $id = (int) $this->student->id;
        $this->setUser($this->student);
        $send = fn(string $part, int $raw, int $max) => observer::statement_received(
            \mod_h5pactivity\event\statement_received::create(['objectid' => $cm->instance, 'context' => $cm->context,
                'other' => ['object' => ['id' => 'x' . ($part === '' ? '' : "?subContentId=$part")],
                    'result' => ['score' => ['raw' => $raw, 'max' => $max]]]])
        );
        $send('q', 0, 1);
        $send('t', 1, 1);
        $send('', 0, 0);
        $this->assertSame([false, true, false], [milestones::has_reached($cm->id, $id, 'q', 0.1, 0),
            milestones::has_reached($cm->id, $id, 't', 1, 0), milestones::has_reached($cm->id, $id, '', 0, 0)]);
        $this->assertSame(['Which one?'], $DB->get_fieldset_select('local_icpro_recall', 'question', 'userid = ?', [$id]));
        $DB->delete_records('local_icpro_progress');
        config::save($cm->id, ['shield' => 1]);
        $send('q', 1, 1);
        $this->assertSame(0, $DB->count_records('local_icpro_progress'));
    }

    /**
     * A deleted item of the content bank leaves pools, links and help texts.
     */
    public function test_deleted_item(): void {
        global $DB;
        $cm = $this->activity(['poolmode' => 1, 'poolcount' => 1]);
        $context = \context_course::instance($this->course->id);
        $id = $this->generator->bank_item($context, $this->generator->question_set([$this->generator->choice('p')]), 'P');
        local\pool::choose($cm->id, [$id]);
        local\remediation::save($cm, (object) ['id' => 0, 'subcontent' => '', 'title' => 'Look', 'content' => 'Help',
            'contentformat' => FORMAT_HTML, 'contentid' => $id, 'minpercent' => 50]);
        $record = $DB->get_record('contentbank_content', ['id' => $id]);
        (new \contenttype_h5p\contenttype($context))->delete_content(new \contenttype_h5p\content($record));
        $this->assertSame([], local\pool::chosen_ids($cm->id));
        $this->assertEquals(0, local\remediation::all($cm->id)[0]->contentid);
        // The learner is told what is missing; no empty exam.
        $this->expectExceptionMessage(get_string('error_poolempty', 'local_icpro'));
        session::open(config::get($cm->id), (int) $this->student->id);
    }

    /**
     * The daily task: old records go, work in progress stays.
     */
    public function test_clean_up(): void {
        global $DB;
        set_config('keepdays', 100, 'local_icpro');
        $config = config::get($this->activity(['telemetry' => 1, 'lockdown' => 1])->id);
        $session = session::open($config, (int) $this->student->id);
        $events = [(object) ['type' => 'opened'], (object) ['type' => 'copy']];
        analytics\telemetry::record($config, $session, $events);
        analytics\telemetry::record($config, $session, $events);
        foreach (['telemetry', 'integrity'] as $table) {
            $oldest = $DB->get_field_sql("SELECT MIN(id) FROM {local_icpro_$table}");
            $DB->set_field('local_icpro_' . $table, 'timecreated', time() - 101 * DAYSECS, ['id' => $oldest]);
        }
        $task = new task\clean_up();
        $DB->set_field('local_icpro_snapshot', 'timecreated', 1);
        $task->execute();
        $this->assertSame([1, 1, 1, 1], array_map(
            fn($table) => $DB->count_records('local_icpro_' . $table),
            ['telemetry', 'integrity', 'session', 'snapshot']
        ));
        // Nobody came back for a month.
        $DB->set_field('local_icpro_session', 'timemodified', time() - 31 * DAYSECS);
        $task->execute();
        $this->assertSame([0, 0], [$DB->count_records('local_icpro_session'), $DB->count_records('local_icpro_snapshot')]);
    }

    /**
     * Every role sees the pages it may open, and no others.
     */
    public function test_menu(): void {
        $cm = $this->activity();
        $tabs = fn(\context $context) => array_keys(local\navigation::tabs($context, 1));
        $course = \context_course::instance($this->course->id);
        $this->setUser($this->student);
        $this->assertSame([[], []], [$tabs($cm->context), $tabs($course)]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
        $this->assertSame(['analytics', 'grade', 'live'], $tabs($cm->context));
        $this->assertSame([], $tabs($course));
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->assertSame(['analytics', 'grade', 'live', 'remedy'], $tabs($cm->context));
        $this->assertNotContains('studio', $tabs($course), 'No model is set up.');
        foreach (['aienabled' => 1, 'aiurl' => 'https://ai.example.com', 'aimodel' => 'm'] as $name => $value) {
            set_config($name, $value, 'local_icpro');
        }
        $this->assertContains('studio', $tabs($course));

        // Knowing the address of a page does not open it.
        $this->setUser($this->student);
        $refused = 0;
        foreach (['analytics', 'grade', 'live', 'remedy'] as $tab) {
            try {
                local\navigation::module_page((int) $cm->id, $tab);
            } catch (\required_capability_exception $e) {
                $refused++;
            }
        }
        foreach (['convert', 'access', 'studio', 'blueprint'] as $tab) {
            try {
                local\navigation::course_page((int) $this->course->id, $tab);
            } catch (\required_capability_exception $e) {
                $refused++;
            }
        }
        $this->assertSame(8, $refused);
    }

    /**
     * Pages with an H5P that counts get the script; hidden labels, other pages and guests do not.
     */
    public function test_script_for_embedded(): void {
        global $PAGE;
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $label = $this->getDataGenerator()->create_module('label', ['course' => $this->course->id]);
        $hidden = $this->getDataGenerator()->create_module('label', ['course' => $this->course->id, 'visible' => 0]);
        foreach ([$label, $hidden] as $activity) {
            config::save($activity->cmid, ['embedded' => 1]);
        }
        $script = function (int $cmid, string $type) use (&$PAGE): string {
            $PAGE = new \moodle_page();
            $PAGE->set_url('/x.php');
            $PAGE->set_course($this->course);
            if ($cmid) {
                $PAGE->set_cm(get_fast_modinfo($this->course)->get_cm($cmid));
            }
            $PAGE->set_pagetype($type);
            hook_callbacks::before_footer(new \core\hook\output\before_footer_html_generation($PAGE->get_renderer('core')));
            preg_match('~xapi_catcher.*?init\((.*?)\)~s', $PAGE->requires->get_end_code(), $match);
            return $match[1] ?? '';
        };
        $this->setUser($this->student);
        $this->assertSame('', $script((int) $page->cmid, 'mod-page-view'));
        config::save($page->cmid, ['embedded' => 1]);
        $this->assertSame("[$page->cmid], true", $script((int) $page->cmid, 'mod-page-view'));
        $this->assertSame("[$label->cmid], false", $script(0, 'course-view-topics'));
        $this->assertSame('', $script(0, 'grade-report-user-index'));
        $this->setGuestUser();
        $this->assertSame('', $script((int) $page->cmid, 'mod-page-view'));
    }
}
