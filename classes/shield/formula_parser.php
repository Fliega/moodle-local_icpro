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
 * Calculates the expressions authors may write between double braces.
 *
 * Only numbers, names, operators and the functions below exist. Nothing is ever run as PHP code.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class formula_parser {
    /** @var int Longest expression, in characters. */
    public const MAXLENGTH = 300;

    /** @var int Deepest nesting. */
    private const MAXDEPTH = 40;

    /** @var array Smallest and largest number of values of each function. */
    private const FUNCTIONS = [
        'rand' => [2, 3], 'choice' => [1, 50], 'round' => [1, 2], 'floor' => [1, 1], 'ceil' => [1, 1], 'abs' => [1, 1],
        'sqrt' => [1, 1], 'min' => [1, 50], 'max' => [1, 50], 'sin' => [1, 1], 'cos' => [1, 1], 'tan' => [1, 1],
        'asin' => [1, 1], 'acos' => [1, 1], 'atan' => [1, 1], 'exp' => [1, 1], 'ln' => [1, 1], 'log' => [1, 1],
    ];

    /** @var array Tokens of the expression. */
    private array $tokens = [];

    /** @var int Next token. */
    private int $position = 0;

    /** @var int Present nesting. */
    private int $depth = 0;

    /**
     * Constructor.
     *
     * @param callable $variable Gets a name and gives its number.
     * @param \local_icpro\local\random $random
     */
    public function __construct(
        /** @var callable Gives the number of a name. */
        private $variable,
        /** @var \local_icpro\local\random Random numbers of this expression. */
        private \local_icpro\local\random $random
    ) {
    }

    /**
     * Calculate an expression.
     *
     * @param string $expression
     * @return float
     * @throws formula_exception
     */
    public function calculate(string $expression): float {
        if (\core_text::strlen($expression) > self::MAXLENGTH) {
            throw new formula_exception('formula_toolong', self::MAXLENGTH);
        }
        $this->tokens = self::tokens($expression);
        $this->position = $this->depth = 0;
        $value = $this->sum();
        if ($this->peek() !== null) {
            throw new formula_exception('formula_syntax', $expression);
        }
        return $value;
    }

    /**
     * Split an expression.
     *
     * @param string $expression
     * @return string[]
     */
    private static function tokens(string $expression): array {
        $pattern = '/\G\s*(\d+(?:\.\d+)?(?:[eE][+-]?\d{1,3})?|\.\d+|[A-Za-z_]\w*|[-+*\/%^(),])/A';
        $tokens = [];
        $offset = 0;
        $expression = rtrim($expression);
        while ($offset < strlen($expression)) {
            if (!preg_match($pattern, $expression, $matches, 0, $offset)) {
                throw new formula_exception('formula_syntax', $expression);
            }
            $tokens[] = $matches[1];
            $offset += strlen($matches[0]);
        }
        return $tokens;
    }

    /**
     * Next token without taking it.
     *
     * @return string|null
     */
    private function peek(): ?string {
        return $this->tokens[$this->position] ?? null;
    }

    /**
     * Take the next token if it is one of these.
     *
     * @param string ...$expected
     * @return string|null
     */
    private function take(string ...$expected): ?string {
        $token = $this->peek();
        if ($token === null || !in_array($token, $expected, true)) {
            return null;
        }
        $this->position++;
        return $token;
    }

    /**
     * Take a token that has to be there.
     *
     * @param string $token
     */
    private function need(string $token): void {
        if ($this->take($token) === null) {
            throw new formula_exception('formula_syntax', implode(' ', $this->tokens));
        }
    }

    /**
     * Refuse results that are no numbers.
     *
     * @param float $value
     * @return float
     */
    private static function finite(float $value): float {
        if (!is_finite($value)) {
            throw new formula_exception('formula_result');
        }
        return $value;
    }

    /**
     * Sums and differences.
     *
     * @return float
     */
    private function sum(): float {
        if (++$this->depth > self::MAXDEPTH) {
            throw new formula_exception('formula_toolong', self::MAXLENGTH);
        }
        $value = $this->product();
        while ($operator = $this->take('+', '-')) {
            $right = $this->product();
            $value = self::finite($operator === '+' ? $value + $right : $value - $right);
        }
        $this->depth--;
        return $value;
    }

    /**
     * Products, quotients and remainders.
     *
     * @return float
     */
    private function product(): float {
        $value = $this->signed();
        while ($operator = $this->take('*', '/', '%')) {
            $right = $this->signed();
            if ($operator !== '*' && $right == 0) {
                throw new formula_exception('formula_result');
            }
            $value = self::finite(match ($operator) {
                '*' => $value * $right,
                '/' => $value / $right,
                default => fmod($value, $right),
            });
        }
        return $value;
    }

    /**
     * Signs. They bind weaker than powers: -2^2 is -4.
     *
     * @return float
     */
    private function signed(): float {
        $sign = 1;
        while ($operator = $this->take('+', '-')) {
            $sign = $operator === '-' ? -$sign : $sign;
        }
        return $sign * $this->power();
    }

    /**
     * Powers, calculated from the right.
     *
     * @return float
     */
    private function power(): float {
        $base = $this->atom();
        if ($this->take('^') === null) {
            return $base;
        }
        if (++$this->depth > self::MAXDEPTH) {
            throw new formula_exception('formula_toolong', self::MAXLENGTH);
        }
        $value = self::finite((float) @pow($base, $this->signed()));
        $this->depth--;
        return $value;
    }

    /**
     * Number, name, function or expression in brackets.
     *
     * @return float
     */
    private function atom(): float {
        if ($this->take('(') !== null) {
            $value = $this->sum();
            $this->need(')');
            return $value;
        }
        $token = $this->peek();
        if ($token === null || preg_match('/^[^\w.]/', $token)) {
            throw new formula_exception('formula_syntax', implode(' ', $this->tokens));
        }
        $this->position++;
        if (is_numeric($token)) {
            return self::finite((float) $token);
        }
        if ($this->take('(') !== null) {
            return $this->call(strtolower($token));
        }
        return match (strtolower($token)) {
            'pi' => M_PI,
            'e' => M_E,
            default => ($this->variable)($token),
        };
    }

    /**
     * Function with its values.
     *
     * @param string $name
     * @return float
     */
    private function call(string $name): float {
        $values = [];
        do {
            $values[] = $this->sum();
        } while ($this->take(',') !== null);
        $this->need(')');
        if (!isset(self::FUNCTIONS[$name])) {
            throw new formula_exception('formula_unknown', $name);
        }
        [$min, $max] = self::FUNCTIONS[$name];
        if (count($values) < $min || count($values) > $max) {
            throw new formula_exception('formula_values', $name);
        }
        return self::finite($this->apply($name, $values));
    }

    /**
     * Calculate a function.
     *
     * @param string $name
     * @param float[] $values
     * @return float
     */
    private function apply(string $name, array $values): float {
        $first = $values[0];
        switch ($name) {
            case 'rand':
                return $this->rand($first, $values[1], $values[2] ?? 1);
            case 'choice':
                return $values[$this->random->between(0, count($values) - 1)];
            case 'round':
                return round($first, (int) max(-10, min(10, $values[1] ?? 0)));
            case 'min':
            case 'max':
                return (float) $name($values);
            case 'ln':
                return $first > 0 ? log($first) : NAN;
            case 'log':
                return $first > 0 ? log10($first) : NAN;
            default:
                // One of the functions of the list with the same name in PHP.
                return (float) $name($first);
        }
    }

    /**
     * Random number between two limits.
     *
     * @param float $min
     * @param float $max
     * @param float $step
     * @return float
     */
    private function rand(float $min, float $max, float $step): float {
        if ($step <= 0 || $max < $min || ($max - $min) / $step > 1e9) {
            throw new formula_exception('formula_values', 'rand');
        }
        $steps = (int) floor(($max - $min) / $step + 1e-9);
        return round($min + $this->random->between(0, $steps) * $step, 10);
    }
}
