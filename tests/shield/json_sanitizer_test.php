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

/**
 * What the browser of a learner gets.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\shield\json_sanitizer
 * @covers \local_icpro\shield\content_tree
 */
final class json_sanitizer_test extends \advanced_testcase {
    /**
     * Settings of an activity.
     *
     * @param array $values
     * @return \stdClass
     */
    private function config(array $values = []): \stdClass {
        return (object) ($values + ['shield' => 1, 'formulas' => 0, 'retrymode' => 0, 'solutionmode' => 0]);
    }

    /**
     * No right answer and no feedback leaves the server.
     */
    public function test_answers_are_removed(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        $params = $generator->question_set([
            $generator->choice('q1'),
            $generator->truefalse('q2', false),
            $generator->part('H5P.Blanks', ['text' => 'Fill in', 'questions' => ['Capital: *Secretville/Hiddentown*']], 'q3'),
            $generator->part('H5P.DragText', ['textField' => 'A *hiddenword* here', 'distractors' => '*other*'], 'q4'),
            $generator->part('H5P.Essay', ['taskDescription' => 'Write', 'keywords' => [['keyword' => 'secretkey']],
                'solution' => ['sample' => 'secret sample']], 'q5'),
            $generator->part('H5P.DragQuestion', ['question' => ['task' => ['elements' => [['dropZones' => ['1']]],
                'dropZones' => [['correctElements' => []],
                    ['correctElements' => ['0'], 'tipsAndFeedback' => ['tip' => 'secret']]]]]], 'q6'),
        ]);
        $params = json_decode(json_encode($params));
        json_sanitizer::for_browser($params, 'H5P.QuestionSet', $this->config(), 5);
        $json = json_encode($params);
        foreach (['"correct":false', 'secret', 'Secretville', 'Hiddentown'] as $needle) {
            $this->assertStringNotContainsString($needle, $json);
        }
        // The words of a drag-and-drop text have to be there.
        $this->assertStringContainsString('hiddenword', $json);
        $this->assertSame(['0', '1'], $params->questions[5]->params->question->task->elements[0]->dropZones);
        // Every zone and every option looks the same.
        $zones = $params->questions[5]->params->question->task->dropZones;
        $this->assertSame($zones[0]->correctElements, $zones[1]->correctElements);
        $this->assertFalse($params->endGame->showResultPage);
    }

    /**
     * The place of a word in a drag-and-drop text says nothing about the right gap.
     */
    public function test_words_are_mixed(): void {
        $first = [];
        for ($seed = 1; $seed <= 300; $seed++) {
            $params = (object) ['textField' => '*one* *two* *three*', 'distractors' => '*four*'];
            json_sanitizer::for_browser($params, 'H5P.DragText', $this->config(), $seed);
            preg_match('/\*(\w+)\*/', $params->textField, $match);
            $first[$match[1]] = ($first[$match[1]] ?? 0) + 1;
        }
        $this->assertCount(4, $first);
        $this->assertGreaterThan(40, min($first));
    }

    /**
     * What the browser gets for a true and for a false statement is the same.
     */
    public function test_truefalse_looks_the_same(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        $texts = [];
        foreach ([true, false] as $correct) {
            $params = json_decode(json_encode($generator->question_set([$generator->truefalse('q', $correct)])));
            json_sanitizer::for_browser($params, 'H5P.QuestionSet', $this->config(), 5);
            $texts[] = json_encode($params);
        }
        $this->assertSame($texts[0], $texts[1]);
    }

    /**
     * Types the server cannot mark are refused.
     */
    public function test_unsupported_types(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        $params = json_decode(json_encode($generator->question_set([$generator->part('H5P.Summary', ['x' => 1], 's')])));
        $this->assertSame(['H5P.Summary'], json_sanitizer::unsupported($params, 'H5P.QuestionSet'));
        $this->expectException(\moodle_exception::class);
        json_sanitizer::for_browser($params, 'H5P.QuestionSet', $this->config(), 5);
    }

    /**
     * Without the shield, the buttons can still be changed for all questions.
     */
    public function test_buttons(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        $params = json_decode(json_encode($generator->question_set([$generator->choice('q1')])));
        json_sanitizer::for_browser(
            $params,
            'H5P.QuestionSet',
            $this->config(['shield' => 0, 'retrymode' => 2, 'solutionmode' => 1]),
            5
        );
        $this->assertFalse($params->questions[0]->params->behaviour->enableRetry);
        $this->assertTrue($params->questions[0]->params->behaviour->enableSolutionsButton);
        $this->assertTrue($params->questions[0]->params->answers[0]->correct);
    }
}
