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

namespace local_icpro\form;

use local_icpro\local\config;
use local_icpro\local\pool;

/**
 * Section of the plugin in the form of an activity.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\form\module_section
 * @covers \local_icpro\local\pool
 * @covers \local_icpro\local\config
 */
final class module_section_test extends \advanced_testcase {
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
     * Fields as the form sends them.
     *
     * @param array $changes
     * @return array
     */
    private function fields(array $changes = []): array {
        return $changes + ['icpro_shield' => 0, 'icpro_lockdown' => 0, 'icpro_sebkeys' => '', 'icpro_poolmode' => 0,
            'icpro_poolcount' => 1, 'icpro_formulas' => 0];
    }

    /**
     * Package as a file that was just uploaded.
     *
     * @param array $questions
     * @return int Number of the draft area.
     */
    private function draft(array $questions): int {
        global $USER;
        $id = file_get_unused_draft_itemid();
        $path = $this->generator->package($this->generator->question_set($questions));
        get_file_storage()->create_file_from_pathname(['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $id, 'filepath' => '/', 'filename' => 'a.h5p'], $path);
        return $id;
    }

    /**
     * Mistakes are named at their field.
     */
    public function test_mistakes(): void {
        $wrong = fn(array $changes) => array_keys(module_section::validate($this->fields($changes)));
        $this->assertSame([], $wrong([]));
        $this->assertSame(['icpro_sebkeys'], $wrong(['icpro_lockdown' => 3, 'icpro_sebkeys' => 'abc']));
        $this->assertSame([], $wrong(['icpro_lockdown' => 3, 'icpro_sebkeys' => str_repeat('0F', 32)]));

        $strange = [$this->generator->part('H5P.Unknown', ['x' => 1], 'u')];
        $errors = module_section::validate($this->fields(['icpro_shield' => 1, 'packagefile' => $this->draft($strange)]));
        $this->assertStringContainsString('H5P.Unknown', $errors['icpro_shield']);
        $good = $this->draft([$this->generator->choice('q')]);
        $this->assertSame([], $wrong(['icpro_shield' => 1, 'packagefile' => $good]));
        $formula = $this->draft([$this->generator->choice('q', '{{a = rand(1, }}')]);
        $this->assertSame(['icpro_formulas'], $wrong(['icpro_formulas' => 1, 'packagefile' => $formula]));
        $this->assertSame([], $wrong(['packagefile' => $formula]));

        // The part for a Page.
        $points = fn($max, $on = 1) => array_keys(module_section::validate(['icpro_embedded' => $on, 'icpro_embeddedmax' => $max]));
        $this->assertSame([['icpro_embeddedmax'], [], ['icpro_embeddedmax'], []], [$points(0), $points(10000), $points(10001),
            $points(0, 0)]);
    }

    /**
     * A pool needs items, a number that fits, and items that can be protected.
     */
    public function test_pool(): void {
        $context = \context_course::instance($this->course->id);
        $items = [];
        $set = $this->generator->question_set([$this->generator->choice('a')]);
        $contents = ['H5P.QuestionSet' => $set, 'H5P.Unknown' => ['x' => 1]];
        foreach ($contents as $library => $params) {
            $items[] = $this->generator->bank_item($context, $params, $library, $library);
        }
        $wrong = fn(array $changes) => array_keys(module_section::validate($this->fields($changes)));
        $chosen = ['icpro_poolmode' => config::POOL_CHOSEN];
        $this->assertSame(['icpro_poolitems'], $wrong($chosen));
        $this->assertSame([], $wrong($chosen + ['icpro_poolitems' => $items, 'icpro_poolcount' => 2]));
        $this->assertSame(['icpro_poolcount'], $wrong($chosen + ['icpro_poolitems' => $items, 'icpro_poolcount' => 3]));
        $this->assertSame(['icpro_poolcount'], $wrong($chosen + ['icpro_poolitems' => $items, 'icpro_poolcount' => 0]));
        $this->assertSame(['icpro_shield'], $wrong($chosen + ['icpro_poolitems' => $items, 'icpro_shield' => 1]));
        $bank = ['icpro_poolmode' => config::POOL_BANK];
        $this->assertSame(['icpro_poolcontextid'], $wrong($bank + ['icpro_poolcontextid' => 1]));
        $this->assertSame([], $wrong($bank + ['icpro_poolcontextid' => $context->id]));
    }

    /**
     * A teacher cannot bring in questions of a bank that is closed to them, also not with a changed request.
     */
    public function test_save(): void {
        $secret = $this->getDataGenerator()->create_course();
        $params = $this->generator->question_set([$this->generator->choice('x')]);
        $foreign = $this->generator->bank_item(\context_course::instance($secret->id), $params, 'Secret');
        $own = $this->generator->bank_item(\context_course::instance($this->course->id), $params, 'Own');
        $cm = $this->generator->activity($this->course, $params, ['manual' => 1,
            'rubric' => '[["Content",[["thin",0],["rich",4]]]]']);
        $rubric = config::get($cm->id)->rubric;
        $data = fn(array $values) => (object) ($values + ['coursemodule' => $cm->id, 'modulename' => 'h5pactivity']);

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        module_section::save($data(['icpro_poolmode' => 1, 'icpro_poolcount' => 1, 'icpro_poolitems' => [$foreign, $own],
            'icpro_poolcontextid' => \context_course::instance($secret->id)->id, 'icpro_rubric' => 'broken',
            'icpro_maxattempts' => 900]));
        $config = config::get($cm->id);
        $this->assertSame([$own], pool::chosen_ids($cm->id));
        $this->assertSame([0, 100, $rubric], [$config->poolcontextid, $config->maxattempts, $config->rubric]);

        // Code that does not know the section changes nothing.
        module_section::save($data([]));
        $this->assertSame(1, config::get($cm->id)->poolmode);

        // Without the right nothing is saved, whatever the request says.
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
        module_section::save($data(['icpro_poolmode' => 0]));
        $this->assertSame(1, config::get($cm->id)->poolmode);
    }

    /**
     * The form of an activity shows the stored values, and people without the right do not see the section.
     */
    public function test_form(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/h5pactivity/mod_form.php');
        $cm = $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q')]),
            ['shield' => 1, 'maxattempts' => 3]
        );
        $html = function () use ($cm, &$PAGE): string {
            $PAGE = new \moodle_page();
            $PAGE->set_course($this->course);
            $PAGE->set_url('/course/modedit.php');
            [$row, , , $data, $section] = get_moduleinfo_data($cm->get_course_module_record(true), $this->course);
            $form = new \mod_h5pactivity_mod_form($data, $section->section, $row, $this->course);
            $form->set_data($data);
            return $form->render();
        };
        $shown = $html();
        $this->assertMatchesRegularExpression('/name="icpro_maxattempts"[^>]*value="3"/s', $shown);
        $this->assertMatchesRegularExpression('/type="checkbox"[^>]*name="icpro_shield"[^>]*checked|'
            . 'name="icpro_shield"[^>]*type="checkbox"[^>]*checked/s', $shown);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $this->assertStringContainsString('icpro_shield', $html());
        role_change_permission(
            current(get_archetype_roles('editingteacher'))->id,
            $cm->context,
            'local/icpro:configure',
            CAP_PROHIBIT
        );
        $this->assertStringNotContainsString('icpro_shield', $html());
    }
}
