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
 * Tests for the way from the question bank to H5P and back.
 *
 * @package    local_icpro
 * @covers \local_icpro\studio\qbank_converter
 * @covers \local_icpro\studio\h5p_factory
 * @covers \local_icpro\studio\pdf_exporter
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class converter_test extends \advanced_testcase {
    /**
     * Generator of the plugin.
     *
     * @return \local_icpro_generator
     */
    private function icpro(): \local_icpro_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_icpro');
    }

    /**
     * Package of an activity as the converter gets it.
     *
     * @param \stdClass $course
     * @param array $questions
     * @return \stored_file
     */
    private function package_file(\stdClass $course, array $questions): \stored_file {
        $cm = $this->icpro()->activity($course, $this->icpro()->question_set($questions));
        return \local_icpro\local\package::of_activity((int) $cm->id);
    }

    public function test_quiz_from_package(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $file = $this->package_file($course, [
            $this->icpro()->choice('a', 'Is A &amp; B &lt; C?'),
            $this->icpro()->truefalse('b', false),
            $this->icpro()->part('H5P.Blanks', ['text' => 'Fill in', 'questions' => [
                '<p>{{a = rand(3, 9)}} and {{b = rand(10, 40)}} give *{{a * b}}*</p>']], 'c'),
            $this->icpro()->part('H5P.Unknown', ['x' => 1], 'd', 'Odd thing'),
        ]);
        [$cmid, $ids, $left] = qbank_converter::to_quiz($file, $course, 'Leaves & more');
        $this->assertCount(3, $ids);
        $this->assertSame(['Odd thing'], array_values($left));
        $quiz = $DB->get_record('quiz', ['id' => get_coursemodule_from_id('quiz', $cmid)->instance], '*', MUST_EXIST);
        $this->assertSame('Leaves & more', $quiz->name);
        $this->assertEquals(0, $DB->get_field('course_modules', 'visible', ['id' => $cmid]));
        $this->assertEquals(3, $DB->count_records('quiz_slots', ['quizid' => $quiz->id]));
        $this->assertGreaterThan(0, (float) $quiz->sumgrades);
        $this->assertEquals(get_config('quiz', 'reviewmarks'), $quiz->reviewmarks);
        // Formulas became numbers, and the right answer fits to them.
        $text = $DB->get_field('question', 'questiontext', ['id' => $ids[2]]);
        $this->assertStringNotContainsString('{{', $text);
        preg_match('/(\d+) and (\d+) give/', $text, $m);
        $child = $DB->get_field('question', 'id', ['parent' => $ids[2]]);
        $this->assertSame((string) ($m[1] * $m[2]), $DB->get_field('question_answers', 'answer', ['question' => $child]));
        // The false statement stays false.
        $right = $DB->get_records_menu('question_answers', ['question' => $ids[1]], '', 'answer, fraction');
        $this->assertEqualsCanonicalizing([1.0, 0.0], array_map('floatval', array_values($right)));
    }

    public function test_quiz_is_removed_without_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $file = $this->package_file($course, [$this->icpro()->part('H5P.Unknown', ['x' => 1], 'd')]);
        try {
            qbank_converter::to_quiz($file, $course, 'Empty');
            $this->fail('An empty quiz was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_noquestions', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('course_modules', ['course' => $course->id, 'deletioninprogress' => 0,
            'module' => $DB->get_field('modules', 'id', ['name' => 'quiz'])]));
    }

    public function test_package_from_question_bank(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $bank = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $bank->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        foreach (['H5P.QuestionSet', 'H5P.MultiChoice', 'H5P.TrueFalse', 'H5P.Blanks', 'H5P.Essay', 'H5P.DragText'] as $name) {
            $this->getDataGenerator()->get_plugin_generator('core_h5p')->create_library_record($name, $name, 1, 0);
        }
        $ids = [];
        $types = ['multichoice' => 'one_of_four', 'truefalse' => 'true', 'shortanswer' => 'frogtoad', 'essay' => 'plain'];
        foreach ($types as $type => $which) {
            $ids[] = (int) $bank->create_question($type, $which, ['category' => $category->id, 'name' => "My $type"])->id;
        }
        $ids[] = (int) $bank->create_question('description', null, ['category' => $category->id, 'name' => 'Only text'])->id;
        $this->assertCount(4, qbank_converter::questions((int) $category->id));
        [$path, $left] = qbank_converter::to_h5p($ids, 'Mixed', false);
        $this->assertSame(['Only text'], array_values($left));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $params = json_decode($zip->getFromName('content/content.json'));
        $zip->close();
        $libraries = array_map(fn($part) => explode(' ', $part->library)[0], $params->questions);
        $this->assertSame(['H5P.MultiChoice', 'H5P.TrueFalse', 'H5P.Blanks', 'H5P.Essay'], $libraries);
        $right = array_filter($params->questions[0]->params->answers, fn($answer) => $answer->correct);
        $this->assertCount(1, $right);
        $this->assertStringContainsString('*', $params->questions[2]->params->questions[0]);
    }

    public function test_sheet_and_key(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $file = $this->package_file($course, [$this->icpro()->choice('a'), $this->icpro()->truefalse('b')]);
        $sheet = pdf_exporter::create($file, 'Zürich & <b>Bern</b>', false, 1);
        $key = pdf_exporter::create($file, 'Zürich & <b>Bern</b>', true, 1);
        $this->assertStringStartsWith('%PDF-', $sheet);
        $this->assertStringStartsWith('%PDF-', $key);
        $this->assertNotSame(strlen($sheet), strlen($key));
    }

    /**
     * Texts of a package may come from anybody.
     */
    public function test_scripts_stay_outside(): void {
        $this->resetAfterTest();
        $evil = '<p>Leaf<img src="x" onerror="alert(1)"></p><script>alert(2)</script>';
        $params = json_decode(json_encode($this->icpro()->question_set([
            $this->icpro()->choice('a', $evil, [$evil, 'Stem']), $this->icpro()->truefalse('b'),
        ])));
        [$xml, $count] = qbank_converter::to_xml($params, 'H5P.QuestionSet');
        $this->assertSame(2, $count);
        $this->assertStringContainsString('Leaf', $xml);
        $this->assertStringNotContainsString('onerror', $xml);
        $answers = ['&lt;img src=x onerror=alert(1)&gt;', 'a &lt;b'];
        $set = (object) ['choices' => [(object) ['question' => 'Leaf?', 'answers' => $answers]]];
        [$xml] = qbank_converter::to_xml($set, 'H5P.SingleChoiceSet');
        $this->assertStringContainsString('&lt;img', $xml);
        $this->assertStringNotContainsString('<img', $xml);
        $this->assertStringNotContainsString('<script', $xml);
    }

    /**
     * Matching, gaps, numbers and several right choices go to H5P and back into the question bank with the same answers.
     */
    public function test_there_and_back(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $bank = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $bank->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        foreach (['H5P.CoursePresentation', 'H5P.MultiChoice', 'H5P.Blanks', 'H5P.DragText'] as $name) {
            $this->getDataGenerator()->get_plugin_generator('core_h5p')->create_library_record($name, $name, 1, 0);
        }
        $ids = [];
        $types = ['multichoice' => 'two_of_four', 'numerical' => 'pi', 'ddwtos' => 'fox', 'match' => 'foursubq'];
        foreach ($types as $type => $which) {
            $ids[] = (int) $bank->create_question($type, $which, ['category' => $category->id, 'name' => "p<0.05 $type"])->id;
        }
        [$path, $left] = qbank_converter::to_h5p($ids, 'Slides', true);
        $this->assertSame([], $left);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $params = json_decode($zip->getFromName('content/content.json'));
        $zip->close();
        $parts = array_column(\local_icpro\shield\content_tree::nodes($params, 'H5P.CoursePresentation'), null, 'title');
        $task = fn(string $type) => $parts["p<0.05 $type"]->params;
        $right = array_filter($task('multichoice')->answers, fn($answer) => $answer->correct);
        $this->assertSame(['One', 'Three'], array_values(array_map(fn($answer) => trim(strip_tags($answer->text)), $right)));
        $this->assertStringContainsString('*3.14*', $task('numerical')->questions[0]);
        $this->assertStringContainsString('The *quick* brown *fox* jumped over the *lazy* dog.', $task('ddwtos')->textField);
        $this->assertStringContainsString('*slow*', $task('ddwtos')->distractors);
        $this->assertStringContainsString('cat *mammal*', $task('match')->textField);
        $this->assertStringContainsString('newt *amphibian*', $task('match')->textField);
        $this->assertStringContainsString('*insect*', $task('match')->distractors);

        $activity = $this->icpro()->activity($course, (array) $params, [], [], 'H5P.CoursePresentation');
        $file = \local_icpro\local\package::of_activity((int) $activity->id);
        [, $new, $left] = qbank_converter::to_quiz($file, $course, 'Back');
        $this->assertSame([], array_values($left));
        $answers = [];
        foreach ($new as $id) {
            $question = \question_bank::load_question($id);
            $question->start_attempt(new \question_attempt_step(), 1);
            $answers[] = array_filter($question->get_correct_response());
            // The question bank only keeps the sign when a blank follows.
            $this->assertStringStartsWith('p< 0.05 ', $question->name);
        }
        $this->assertSame([2, 1, 3, 3], array_map('count', $answers));
        $this->assertContains('3.14', $answers[1]);
        $multi = $DB->get_records('question_answers', ['question' => $new[0]], 'id');
        $this->assertEqualsWithDelta(0, array_sum(array_column($multi, 'fraction')), 0.001);
    }
}
