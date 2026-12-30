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
 * Numbers from formulas.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\shield\formula_engine
 * @covers \local_icpro\shield\formula_parser
 * @covers \local_icpro\shield\formula_exception
 */
final class formula_test extends \advanced_testcase {
    /**
     * Apply formulas to one text.
     *
     * @param string $text
     * @param int $seed
     * @return string
     */
    private function apply(string $text, int $seed = 7): string {
        $params = (object) ['text' => $text];
        (new formula_engine($seed))->apply($params, 'H5P.Text');
        return $params->text;
    }

    /**
     * Expressions and their results.
     *
     * @return array[]
     */
    public static function expressions(): array {
        return [
            ['{{2 + 3 * 4}}', '14'], ['{{(2 + 3) * 4}}', '20'], ['{{2 ^ 3 ^ 2}}', '512'], ['{{-2 ^ 2}}', '-4'],
            ['{{7 / 2}}', '3.5'], ['{{round(10 / 3, 2)}}', '3.33'], ['{{sqrt(16) + abs(-3)}}', '7'],
            ['{{0.1 + 0.2}}', '0.3'], ['{{max(3, 9, 4)}}', '9'], ['{{#a = 5}}{{a * 2}}', '10'],
            ['Without a formula {a}', 'Without a formula {a}'],
        ];
    }

    /**
     * Calculate.
     *
     * @dataProvider expressions
     * @param string $text
     * @param string $expected
     */
    public function test_expressions(string $text, string $expected): void {
        $this->assertSame($expected, $this->apply($text));
    }

    /**
     * The same attempt always gets the same numbers, other attempts get others.
     */
    public function test_seed(): void {
        $text = '{{a = rand(1, 1000000)}}+{{a}}';
        $this->assertSame($this->apply($text, 1), $this->apply($text, 1));
        $this->assertNotSame($this->apply($text, 1), $this->apply($text, 2));
        [$first, $second] = explode('+', $this->apply($text, 1));
        $this->assertSame($first, $second);
    }

    /**
     * Mistakes and attacks.
     *
     * @return array[]
     */
    public static function mistakes(): array {
        return [
            ['{{1 / 0}}', 'formula_result'], ['{{b}}', 'formula_name'], ['{{a = b}}{{b = a}}', 'formula_circle'],
            ['{{phpinfo()}}', 'formula_syntax'], ['{{system(1)}}', 'formula_unknown'], ['{{2 +}}', 'formula_syntax'],
            ['{{a = 1}}{{a = 2}}', 'formula_twice'], ['{{9 ^ 9 ^ 9 ^ 9}}', 'formula_result'], ['{{rand(1)}}', 'formula_values'],
        ];
    }

    /**
     * Every mistake has its message.
     *
     * @dataProvider mistakes
     * @param string $text
     * @param string $code
     */
    public function test_mistakes(string $text, string $code): void {
        try {
            $this->apply($text);
            $this->fail('No exception');
        } catch (formula_exception $e) {
            $this->assertSame($code, $e->errorcode);
            $this->assertTrue(get_string_manager()->string_exists($code, 'local_icpro'));
        }
    }

    /**
     * A question can use the numbers of the content around it.
     */
    public function test_names_of_the_parent(): void {
        $params = json_decode(json_encode(['intro' => '{{x = 6}}', 'questions' => [[
            'library' => 'H5P.Text 1.1', 'subContentId' => 'a',
            'params' => ['text' => '{{x * 7}}']]]]));
        (new formula_engine(1))->apply($params, 'H5P.QuestionSet');
        $this->assertSame('42', $params->questions[0]->params->text);
    }
}
