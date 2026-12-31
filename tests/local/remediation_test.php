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
 * Help after a mistake: from the form to the page of the learner.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\local\remediation
 * @covers \local_icpro\form\remedy
 * @covers \local_icpro\local\text
 */
final class remediation_test extends \advanced_testcase {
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
     * Activity with one question.
     *
     * @return \cm_info
     */
    private function lesson(): \cm_info {
        return $this->generator->activity(
            $this->course,
            $this->generator->question_set([$this->generator->choice('q', 'Is p<0.05 & small?'),
                $this->generator->part('H5P.AdvancedText', ['text' => 'Read'], 'text')]),
            ['remediate' => 1]
        );
    }

    /**
     * Values of the form.
     *
     * @param array $changes
     * @return \stdClass
     */
    private function values(array $changes = []): \stdClass {
        return (object) ($changes + ['id' => 0, 'subcontent' => 'q', 'title' => 'Again', 'content' => '<p>Read page 5</p>',
            'contentformat' => FORMAT_HTML, 'contentid' => 0, 'minpercent' => 80]);
    }

    /**
     * Titles that teachers type, and what learners read.
     *
     * @return array[]
     */
    public static function titles(): array {
        return [
            'less than' => ['When p<0.05 & n>30', 'When p<0.05 & n>30'],
            'less than a letter' => ['Why a<b', 'Why a<b'],
            'markup' => ['<b>Leaves</b><script>alert(1)</script>', 'Leavesalert(1)'],
        ];
    }

    /**
     * A title reaches the learner as it was typed, without markup.
     *
     * @dataProvider titles
     * @param string $typed
     * @param string $read
     */
    public function test_title(string $typed, string $read): void {
        $cm = $this->lesson();
        remediation::save($cm, $this->values(['title' => $typed]));
        $this->setUser($this->student);
        [$help] = remediation::for_player($cm);
        $this->assertSame([$read, 'q', 0.8], [$help['title'], $help['subcontent'], $help['minscaled']]);
    }

    /**
     * A title in two languages stays complete, and the filter chooses one.
     */
    public function test_title_in_two_languages(): void {
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        \filter_manager::reset_caches();
        $cm = $this->lesson();
        $title = '<span lang="en" class="multilang">Leaves & roots</span><span lang="de" class="multilang">Blatt</span>';
        remediation::save($cm, $this->values(['title' => $title]));
        $this->assertSame($title, remediation::all($cm->id)[0]->title);
        $this->assertSame('Leaves & roots', remediation::for_player($cm)[0]['title']);
    }

    /**
     * Entries are changed and deleted in their own activity only, and the values stay in their limits.
     */
    public function test_entries(): void {
        global $DB;
        $cm = $this->lesson();
        $other = $this->lesson();
        remediation::save($cm, $this->values(['minpercent' => 900, 'subcontent' => 'unknown']));
        $row = remediation::all($cm->id)[0];
        $this->assertNull($row->subcontent);
        $this->assertEquals(1, $row->minscaled);
        remediation::save($cm, $this->values(['id' => $row->id, 'title' => 'Changed', 'minpercent' => -3]));
        $this->assertSame('Changed', remediation::all($cm->id)[0]->title);
        $this->assertEqualsWithDelta(0.01, remediation::all($cm->id)[0]->minscaled, 0.0001);
        remediation::delete($other->id, (int) $row->id);
        $this->assertCount(1, remediation::all($cm->id));
        try {
            remediation::save($other, $this->values(['id' => $row->id]));
            $this->fail('Entry of another activity changed.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertCount(0, remediation::all($other->id));
        }
        remediation::delete($cm->id, (int) $row->id);
        $this->assertSame(0, $DB->count_records('local_icpro_remedy'));
    }

    /**
     * Only an item of a content bank that the teacher can open may be linked.
     */
    public function test_foreign_item(): void {
        $secret = $this->getDataGenerator()->create_course();
        $foreign = $this->generator->bank_item(
            \context_course::instance($secret->id),
            $this->generator->question_set([$this->generator->choice('x')]),
            'Secret'
        );
        $cm = $this->lesson();
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->expectExceptionMessage(get_string('error_item', 'local_icpro'));
        remediation::save($cm, $this->values(['contentid' => $foreign]));
    }

    /**
     * The menu names the parts that can be answered, not the texts and pictures.
     */
    public function test_parts(): void {
        $this->assertSame(
            ['' => get_string('wholeactivity', 'local_icpro'), 'q' => 'Is p<0.05 & small? (MultiChoice)'],
            remediation::parts($this->lesson()->id)
        );
    }

    /**
     * The form needs a title and some content.
     */
    public function test_form(): void {
        global $PAGE;
        $PAGE->set_url('/local/icpro/remedy.php');
        $form = new \local_icpro\form\remedy(null, ['parts' => ['' => 'All', 'q' => 'p<0.05'], 'items' => [5 => 'Leaves']]);
        $check = fn(string $title, string $text, int $item = 0) => array_keys($form->validation(
            ['title' => $title, 'content' => ['text' => $text], 'contentid' => $item],
            []
        ));
        $this->assertSame([], $check('p<0.05', '<p>Read</p>'));
        $this->assertSame(['title', 'content'], $check('<b></b>', '<p> </p>'));
        $this->assertSame([], $check('Film', '', 5));
        $this->assertSame([], $check('Picture', '<img src="x">'));
        $this->assertStringContainsString('p&lt;0.05', $form->render());
    }
}
