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

namespace local_icpro\shield;

use local_icpro\shield\type\question;

/**
 * Marks of the question types.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\shield\type\question
 * @covers \local_icpro\shield\type\multichoice
 * @covers \local_icpro\shield\type\truefalse
 * @covers \local_icpro\shield\type\blanks
 * @covers \local_icpro\shield\type\dragtext
 * @covers \local_icpro\shield\type\markthewords
 * @covers \local_icpro\shield\type\dragquestion
 */
final class question_test extends \advanced_testcase {
    /**
     * No sign of the right words is left in the text for the browser.
     */
    public function test_marked_words_are_hidden(): void {
        $params = json_decode(json_encode(['textField' => '<p>A *leaf*** &#42;stem&#42; is* green**</p>', 'behaviour' => []]));
        $params->behaviour = new \stdClass();
        $config = (object) ['shield' => 1, 'formulas' => 0, 'reveal' => 0, 'retrymode' => 0, 'solutionmode' => 0];
        \local_icpro\shield\json_sanitizer::for_browser($params, 'H5P.MarkTheWords', $config, 1);
        $this->assertSame('<p>A leaf** stem is green**</p>', $params->textField);
    }

    /**
     * Responses and their marks.
     *
     * @return array[]
     */
    public static function responses(): array {
        $answers = fn(array $correct) => array_map(fn($right) => ['text' => 'x', 'correct' => $right], $correct);
        $single = ['answers' => $answers([true, false, false]), 'behaviour' => ['type' => 'auto']];
        $multi = ['answers' => $answers([true, true, false, false]), 'behaviour' => ['type' => 'auto']];
        $point = ['answers' => $answers([true, true, false]), 'behaviour' => ['singlePoint' => true, 'passPercentage' => 100]];
        $blanks = ['questions' => ['<p>The *cat/dog* has *4:a tip* legs</p>', '<p>Weight *2.5*</p>'],
            'behaviour' => ['caseSensitive' => false]];
        $strict = ['questions' => ['*Berlin*'], 'behaviour' => ['caseSensitive' => true]];
        $spelling = ['questions' => ['*photosynthesis*'],
            'behaviour' => ['acceptSpellingErrors' => true, 'caseSensitive' => false]];
        $drag = ['question' => ['task' => [
            'elements' => [['dropZones' => ['0', '1']], ['dropZones' => ['0', '1']],
                ['dropZones' => ['0', '1'], 'multiple' => true]],
            'dropZones' => [['correctElements' => ['0', '2']], ['correctElements' => ['1', '2']]],
        ]], 'behaviour' => ['applyPenalties' => true]];
        return [
            'single right' => ['H5P.MultiChoice', $single, '0', [1, 1]],
            'single wrong' => ['H5P.MultiChoice', $single, '1', [0, 1]],
            'single with every option sent' => ['H5P.MultiChoice', $single, '0[,]1[,]2', [0, 1]],
            'several right' => ['H5P.MultiChoice', $multi, '0[,]1', [2, 2]],
            'several with one wrong' => ['H5P.MultiChoice', $multi, '0[,]1[,]2', [1, 2]],
            'several, everything chosen' => ['H5P.MultiChoice', $multi, '0[,]1[,]2[,]3', [0, 2]],
            'the same option twice' => ['H5P.MultiChoice', $multi, '0[,]0', [1, 2]],
            'an option that does not exist' => ['H5P.MultiChoice', $multi, '0[,]9[,]x', [1, 2]],
            'one point for all, half right' => ['H5P.MultiChoice', $point, '0', [0, 1]],
            'one point for all, right' => ['H5P.MultiChoice', $point, '0[,]1', [1, 1]],
            'nothing chosen' => ['H5P.MultiChoice', $single, '', [0, 1]],
            'true' => ['H5P.TrueFalse', ['correct' => 'true'], 'true', [1, 1]],
            'false for true' => ['H5P.TrueFalse', ['correct' => 'true'], 'false', [0, 1]],
            'false' => ['H5P.TrueFalse', ['correct' => 'false'], 'false', [1, 1]],
            'gaps right' => ['H5P.Blanks', $blanks, 'dog[,]4[,]2,5', [3, 3]],
            'gaps in capitals' => ['H5P.Blanks', $blanks, 'DOG[,]4[,]2.50', [3, 3]],
            'gaps in the wrong order' => ['H5P.Blanks', $blanks, '4[,]cat[,]2.5', [1, 3]],
            'gaps left out' => ['H5P.Blanks', $blanks, '[,][,]2.5', [1, 3]],
            'capitals count' => ['H5P.Blanks', $strict, 'berlin', [0, 1]],
            'small mistake allowed' => ['H5P.Blanks', $spelling, 'fotosynthesis', [1, 1]],
            'other word' => ['H5P.Blanks', $spelling, 'respiration', [0, 1]],
            'dragged right' => ['H5P.DragQuestion', $drag, '0[.]0[,]1[.]1[,]0[.]2[,]1[.]2', [4, 4]],
            'dragged with a mistake' => ['H5P.DragQuestion', $drag, '1[.]0[,]1[.]1', [0, 4]],
            'asterisk behind a marked word' => ['H5P.MarkTheWords', ['textField' => '<p>A *leaf*** is green</p>'], '1', [1, 1]],
            'an element in two zones' => ['H5P.DragQuestion', $drag, '0[.]0[,]1[.]0', [1, 4]],
        ];
    }

    /**
     * Marks follow the rules of the content types.
     *
     * @dataProvider responses
     * @param string $library
     * @param array $params
     * @param string $response
     * @param int[] $expected
     */
    public function test_grade(string $library, array $params, string $response, array $expected): void {
        $this->assertSame($expected, question::create($library, json_decode(json_encode($params)))->grade($response));
    }

    /**
     * The right answers of each type get full marks, also after a way through the format of xAPI.
     */
    public function test_pattern_gets_full_marks(): void {
        $samples = [
            'H5P.MultiChoice' => ['answers' => [['text' => 'a', 'correct' => true], ['text' => 'b', 'correct' => false]]],
            'H5P.TrueFalse' => ['correct' => 'false'],
            'H5P.Blanks' => ['questions' => ['*one* and *two/2*']],
            'H5P.DragText' => ['textField' => 'The *sky* is *blue:colour*', 'distractors' => '*green*'],
            'H5P.MarkTheWords' => ['textField' => 'A *dog* and a cat and a *bird*.'],
        ];
        foreach ($samples as $library => $params) {
            $question = question::create($library, json_decode(json_encode($params)));
            [$raw, $max] = $question->grade(preg_replace('/^\{.*?\}/', '', $question->pattern()[0]));
            $this->assertSame($max, $raw, $library);
            $this->assertGreaterThan(0, $max, $library);
            $this->assertNotEmpty($question->solutions(), $library);
        }
    }

    /**
     * Texts keep a comparison sign and lose their tags.
     */
    public function test_text(): void {
        $this->assertSame('p<0.05 & A > B', question::text('<p>p<0.05&nbsp;&amp; <strong>A</strong> &gt; B</p>'));
    }

    /**
     * Other content types have no question.
     */
    public function test_unknown_type(): void {
        $this->assertNull(question::create('H5P.Summary', new \stdClass()));
    }
}
