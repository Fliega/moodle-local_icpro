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

use local_icpro\local\random;

/**
 * Replaces expressions such as {{a = rand(10, 50)}} and {{a * 2}} in the texts of an H5P.
 *
 * Every attempt has a seed, and the same seed always gives the same numbers. A name counts for the question it is written
 * in and for everything inside of it. An expression that starts with # is calculated but not shown.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_engine {
    /** @var string Expression between double braces. */
    private const PATTERN = '/\{\{(#?)\s*(?:([A-Za-z_]\w*)\s*=(?!=))?([^{}]{1,2000})\}\}/u';

    /** @var int Most expressions in one H5P. */
    private const MAXEXPRESSIONS = 2000;

    /** @var array[] Expressions by content and name. */
    private array $definitions = [];

    /** @var array Calculated numbers by content and name. */
    private array $values = [];

    /** @var array Names being calculated, to find circles. */
    private array $open = [];

    /** @var \stdClass[] Contents of the H5P. */
    private array $nodes;

    /**
     * Constructor.
     *
     * @param int $seed
     */
    public function __construct(
        /** @var int Seed of the attempt. */
        private int $seed
    ) {
    }

    /**
     * Calculate all expressions of an H5P.
     *
     * @param \stdClass $params Changed in place.
     * @param string $library
     * @return int Number of expressions.
     * @throws formula_exception
     */
    public function apply(\stdClass $params, string $library): int {
        $this->nodes = content_tree::nodes($params, $library);
        $this->definitions = $this->values = $this->open = [];
        $count = 0;
        // Names first: in the stored order, answers often come before the question that defines their numbers.
        foreach ($this->nodes as $index => $node) {
            content_tree::map_strings($node->params, function (string $text) use ($index, &$count): string {
                if (str_contains($text, '{{') && preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER)) {
                    $count += count($matches);
                    foreach ($matches as $match) {
                        $this->define($index, $match);
                    }
                }
                return $text;
            });
        }
        if ($count > self::MAXEXPRESSIONS) {
            throw new formula_exception('formula_toomany', self::MAXEXPRESSIONS);
        }
        if ($count) {
            foreach ($this->nodes as $index => $node) {
                $number = 0;
                content_tree::map_strings($node->params, function (string $text) use ($index, &$number): string {
                    return str_contains($text, '{{') ? $this->replace($text, $index, $number) : $text;
                });
            }
        }
        return $count;
    }

    /**
     * Remember the expression of a name.
     *
     * @param int $index
     * @param string[] $match
     */
    private function define(int $index, array $match): void {
        if ($match[2] === '') {
            return;
        }
        $expression = self::plain($match[3]);
        if (($this->definitions[$index][$match[2]] ?? $expression) !== $expression) {
            throw new formula_exception('formula_twice', $match[2]);
        }
        $this->definitions[$index][$match[2]] = $expression;
    }

    /**
     * Expression as the author typed it; the editor stores entities.
     *
     * @param string $expression
     * @return string
     */
    private static function plain(string $expression): string {
        return trim(preg_replace('/\x{00A0}/u', ' ', html_entity_decode($expression, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * Replace the expressions of one text.
     *
     * @param string $text
     * @param int $index
     * @param int $number Counts expressions without a name.
     * @return string
     */
    private function replace(string $text, int $index, int &$number): string {
        return preg_replace_callback(self::PATTERN, function (array $match) use ($index, &$number): string {
            if ($match[2] !== '') {
                $value = $this->value($match[2], $index);
            } else {
                $value = $this->calculate(self::plain($match[3]), $index, '#' . $number++);
            }
            return $match[1] === '#' ? '' : self::format($value);
        }, $text);
    }

    /**
     * Number of a name, looked up in the content and in the ones around it.
     *
     * @param string $name
     * @param int $index
     * @return float
     */
    private function value(string $name, int $index): float {
        for ($at = $index; $at !== null; $at = $this->nodes[$at]->parent) {
            if (isset($this->values[$at][$name])) {
                return $this->values[$at][$name];
            }
            if (isset($this->definitions[$at][$name])) {
                if (isset($this->open[$at . $name])) {
                    throw new formula_exception('formula_circle', $name);
                }
                $this->open[$at . $name] = true;
                $this->values[$at][$name] = $this->calculate($this->definitions[$at][$name], $at, $name);
                unset($this->open[$at . $name]);
                return $this->values[$at][$name];
            }
        }
        throw new formula_exception('formula_name', $name);
    }

    /**
     * Calculate one expression.
     *
     * @param string $expression
     * @param int $index
     * @param string $purpose
     * @return float
     */
    private function calculate(string $expression, int $index, string $purpose): float {
        // This text decides which numbers people get. If it changes, open attempts show other numbers than before.
        $random = new random($this->seed, 'formula/' . ($this->nodes[$index]->id ?: $index) . '/' . $purpose);
        return (new formula_parser(fn(string $name): float => $this->value($name, $index), $random))->calculate($expression);
    }

    /**
     * Number as text, with at most ten significant digits.
     *
     * @param float $value
     * @return string
     */
    public static function format(float $value): string {
        $value = (float) sprintf('%.10g', $value);
        if ($value == 0) {
            return '0';
        }
        $digits = max(0, min(14, 9 - (int) floor(log10(abs($value)))));
        $text = number_format($value, $digits, '.', '');
        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
