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

namespace local_icpro\studio;

/**
 * Tests for content of a language model, repairs, blueprints and bulk changes.
 *
 * @package    local_icpro
 * @covers \local_icpro\studio\ai_builder
 * @covers \local_icpro\studio\ai_client
 * @covers \local_icpro\studio\material
 * @covers \local_icpro\studio\pdf_text
 * @covers \local_icpro\studio\wcag_fixer
 * @covers \local_icpro\studio\blueprints
 * @covers \local_icpro\studio\bulk_manager
 * @covers \local_icpro\studio\package_store
 * @covers \local_icpro\task\build_content
 * @covers \local_icpro\task\sync_blueprint
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class authoring_test extends \advanced_testcase {
    /**
     * Generator of the plugin.
     *
     * @return \local_icpro_generator
     */
    private function icpro(): \local_icpro_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_icpro');
    }

    /**
     * File with some text.
     *
     * @param string $name
     * @param string $content
     * @return \stored_file
     */
    private function material_file(string $name, string $content): \stored_file {
        return get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_icpro', 'filearea' => 'unittest', 'itemid' => 0, 'filepath' => '/',
            'filename' => $name], $content);
    }

    public function test_answer_of_model_is_checked(): void {
        $this->resetAfterTest();
        foreach (['H5P.MultiChoice', 'H5P.TrueFalse', 'H5P.Blanks'] as $name) {
            $this->getDataGenerator()->get_plugin_generator('core_h5p')->create_library_record($name, $name, 1, 0);
        }
        $data = ai_client::parse('Sure! Here it is: {"questions": [
            {"type": "choice", "question": "<script>x</script>?", "options": [{"text": "A", "correct": true}, {"text": "B"}]},
            {"type": "choice", "question": "All right?",
                "options": [{"text": "A", "correct": true}, {"text": "B", "correct": true}]},
            {"type": "choice", "question": "One option?", "options": [{"text": "A", "correct": true}]},
            {"type": "truefalse", "question": "Text instead of a value", "correct": "yes"},
            {"type": "truefalse", "question": "Fine", "correct": false},
            {"type": "blank", "sentence": "No gap"}, {"type": "blank", "sentence": "One *gap* here"}, "nonsense", 5],
            "cards": [{"front": "a", "back": "b"}, {"front": "", "back": "b"}, {"front": ["x"], "back": "b"}]} Good luck!');
        $questions = ai_builder::questions($data, 10);
        $this->assertCount(3, $questions);
        $this->assertStringNotContainsString('<script>', json_encode(array_column($questions, 'params')));
        $this->assertCount(1, ai_builder::questions($data, 1));
        $this->assertSame([['front' => 'a', 'back' => 'b']], ai_builder::cards($data, 10));
        $this->assertNull(ai_client::parse('no json'));
        $this->assertSame([], ai_builder::questions(new \stdClass(), 5));
    }

    public function test_task_creates_draft_and_tells(): void {
        global $DB, $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        foreach (['H5P.QuestionSet', 'H5P.TrueFalse', 'H5P.Dialogcards'] as $name) {
            $this->getDataGenerator()->get_plugin_generator('core_h5p')->create_library_record($name, $name, 1, 0);
        }
        set_config('aienabled', 1, 'local_icpro');
        set_config('aiurl', 'https://ai.example.com/v1', 'local_icpro');
        set_config('aimodel', 'm', 'local_icpro');
        set_config('aidaily', 1, 'local_icpro');
        $this->setUser($teacher);
        $context = \context_course::instance($course->id);
        $data = (object) ['title' => 'Cells & more', 'material' => str_repeat('A cell. ', 20), 'questions' => 1, 'cards' => 0,
            'language' => ''];
        ai_builder::queue($context, $data);
        $this->assertSame(1, ai_builder::waiting());
        try {
            ai_builder::queue($context, $data);
            $this->fail('The daily limit was ignored.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_ailimit', $e->errorcode);
        }
        \curl::mock_response(json_encode(['choices' => [['message' => ['content' =>
            '{"questions": [{"type": "truefalse", "question": "Cells live.", "correct": true}]}']]]]));
        $sink = $this->redirectMessages();
        $this->runAdhocTasks(\local_icpro\task\build_content::class);
        $this->assertCount(1, $sink->get_messages());
        $content = $DB->get_record('contentbank_content', ['contextid' => $context->id], '*', MUST_EXIST);
        $this->assertSame('Cells & more', $content->name);
        $this->assertEquals($teacher->id, $content->usercreated);
        $this->assertEquals(\core_contentbank\content::VISIBILITY_UNLISTED, $content->visibility);
    }

    public function test_material(): void {
        $this->resetAfterTest();
        $long = str_repeat('Leaves are green. ', 10);
        $html = material::from_file($this->material_file('a.html', "<nav>Menu</nav><p>$long</p><script>evil()</script>"));
        $this->assertStringContainsString('Leaves are green.', $html);
        $this->assertStringNotContainsString('evil', $html);
        $this->assertStringNotContainsString('Menu', $html);
        $captions = material::from_file($this->material_file('a.vtt', "WEBVTT\n\n1\n00:01.000 --> 00:02.000\n$long"));
        $this->assertStringNotContainsString('-->', $captions);
        $this->expectException(\moodle_exception::class);
        material::from_file($this->material_file('short.txt', 'Too short'));
    }

    public function test_text_of_pdf(): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->resetAfterTest();
        $pdf = new \pdf();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 12);
        $pdf->Write(6, str_repeat('Chlorophyll absorbs light (red and blue). ', 6));
        $text = (new pdf_text($pdf->Output('', 'S')))->text();
        $this->assertStringContainsString('Chlorophyll absorbs light (red and blue).', preg_replace('/\s+/', ' ', $text));
        $this->assertSame('', trim((new pdf_text('%PDF-1.4 broken << /Length 9999999999 >> stream'))->text()));
    }

    public function test_repairs(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->icpro()->activity($course, $this->icpro()->question_set([
            $this->icpro()->part('H5P.Image', ['file' => ['path' => 'images/leaf.png'], 'alt' => ''], 'i', 'Leaf'),
            $this->icpro()->part('H5P.AdvancedText', ['text' => '<p style="color:#eeeeee">Pale</p>'], 't', 'Text'),
            $this->icpro()->part('H5P.Video', ['sources' => [['path' => 'videos/a.mp4']]], 'v', 'Film'),
        ]));
        $read = fn() => \local_icpro\local\package::read(\local_icpro\local\package::of_activity((int) $cm->id));
        $content = $read();
        $problems = wcag_fixer::check($content->params, $content->library);
        $this->assertEqualsCanonicalizing(['alt', 'contrast', 'captions'], array_column($problems, 'kind'));
        $ids = array_column($problems, 'id', 'kind');
        $done = wcag_fixer::repair(
            'a' . $cm->id,
            [$ids['alt'] => 'A "green" leaf & stem'],
            [$ids['captions'] => "WEBVTT\n\n00:00.000 --> 00:01.000\nHello"],
            true,
            'en'
        );
        $this->assertSame(3, $done);
        $content = $read();
        $this->assertSame([], wcag_fixer::check($content->params, $content->library));
        $this->assertSame('A "green" leaf & stem', $content->params->questions[0]->params->alt);
        $this->assertFalse(wcag_fixer::is_captions('<script>-->'));
        $this->assertSame(0, wcag_fixer::repair_contrast('<p style="color:#000000">Dark</p>')[1]);
    }

    public function test_blueprint_updates_activity_and_raises_only(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // The master has the right answer now; the activity still has the wrong key.
        $fixed = $this->icpro()->question_set([$this->icpro()->truefalse('a', true)]);
        $cm = $this->icpro()->activity(
            $course,
            $this->icpro()->question_set([$this->icpro()->truefalse('a', false)]),
            ['shield' => 1]
        );
        $this->setUser($student);
        $config = \local_icpro\local\config::get((int) $cm->id);
        $session = \local_icpro\local\session::open($config, (int) $student->id);
        $service = new \local_icpro\local\submission_service(get_fast_modinfo($course->id, $student->id)->get_cm($cm->id), $config);
        $service->submit($session->token, 'first', $this->icpro()->statements(['a' => 'true']), 5);
        $this->assertEquals(0, $DB->get_field('h5pactivity_attempts', 'rawscore', ['userid' => $student->id]));
        $this->setAdminUser();
        $master = $this->icpro()->bank_item(\context_course::instance($course->id), $fixed, 'Master');
        blueprints::link($master, (int) $cm->id, true, true);
        $this->expectOutputString("Changed activities: 1\n");
        $this->runAdhocTasks(\local_icpro\task\sync_blueprint::class);
        $this->assertEquals(1, $DB->get_field('h5pactivity_attempts', 'rawscore', ['userid' => $student->id]));
        $this->assertEquals(blueprints::DONE, $DB->get_field('local_icpro_blueprint', 'status', ['cmid' => $cm->id]));
        $this->assertSame(0, blueprints::sync($master));
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->setUser($teacher);
        $this->assertFalse(blueprints::may_change((int) $cm->id));
        $this->assertSame([], blueprints::links([\context_course::instance($course->id)->id]));
    }

    public function test_bulk_changes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $cms = [];
        for ($i = 0; $i < 3; $i++) {
            $cms[] = (int) $this->icpro()->activity($course, $this->icpro()->question_set([$this->icpro()->choice('a')]))->id;
        }
        $this->assertSame(2, bulk_manager::apply([$cms[0], $cms[1]], ['retrymode' => 2], []));
        $modes = array_map(fn($id) => (int) \local_icpro\local\config::get($id)->retrymode, $cms);
        $this->assertSame([2, 2, 0], $modes);
    }

    /**
     * A better grade of a teacher stays when the marks are worked out again.
     */
    public function test_regrade_keeps_manual_grades(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $parts = fn(bool $right) => $this->icpro()->question_set([
            $this->icpro()->truefalse('a', $right), $this->icpro()->part('H5P.Essay', ['taskDescription' => 'Leaf'], 'e'),
        ]);
        $cm = $this->icpro()->activity($course, $parts(false), ['shield' => 1, 'manual' => 1]);
        $config = \local_icpro\local\config::get((int) $cm->id);
        $this->setUser($student);
        $session = \local_icpro\local\session::open($config, (int) $student->id);
        (new \local_icpro\local\submission_service($cm, $config))->submit(
            $session->token,
            'a',
            $this->icpro()->statements(['a' => 'true', 'e' => 'Green']),
            5
        );
        $this->setAdminUser();
        $answers = \local_icpro\gradebook\rubric_grader::answers($cm, false);
        \local_icpro\gradebook\rubric_grader::grade($cm, (int) key($answers), [], 50, '');
        $before = $DB->get_record('h5pactivity_attempts', ['userid' => $student->id]);
        $master = $this->icpro()->bank_item(\context_course::instance($course->id), $parts(true), 'Master');
        blueprints::link($master, (int) $cm->id, true, true);
        $this->assertSame(1, blueprints::sync($master));
        $after = $DB->get_record('h5pactivity_attempts', ['userid' => $student->id]);
        $this->assertEquals([$before->rawscore + 1, $before->maxscore], [$after->rawscore, $after->maxscore]);
    }

    /**
     * Changes stop when the person who made the link may not change the activity any more.
     */
    public function test_blueprint_of_somebody_who_left(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $cm = $this->icpro()->activity($course, $this->icpro()->question_set([$this->icpro()->truefalse('a')]));
        $set = $this->icpro()->question_set([$this->icpro()->truefalse('a', false)]);
        $master = $this->icpro()->bank_item(\context_course::instance($course->id), $set, 'Master');
        $this->setUser($teacher);
        blueprints::link($master, (int) $cm->id, true, false);
        role_unassign_all(['userid' => $teacher->id]);
        $this->setAdminUser();
        $this->assertSame(0, blueprints::sync($master));
        $this->assertEquals(0, $DB->get_field('local_icpro_blueprint', 'autosync', ['cmid' => $cm->id]));
        $this->assertSame(1, blueprints::sync($master, (int) $cm->id, (int) get_admin()->id));
    }
}
