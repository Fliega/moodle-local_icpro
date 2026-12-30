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

namespace local_icpro\shield\type;

use local_icpro\local\random;

/**
 * H5P.DragText. A response is the word dropped into each gap in order.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dragtext extends question {
    /** @var string Text between two asterisks. */
    private const GAP = '/\*([^*]+)\*/u';

    /**
     * Words between asterisks, without tip and feedback.
     *
     * @param string $name Field of the parameters.
     * @return string[]
     */
    private function words(string $name): array {
        preg_match_all(self::GAP, (string) ($this->params->$name ?? ''), $matches);
        return array_map(fn($content) => trim(preg_split('/:|\\\\[+-]/', $content, 2)[0]), $matches[1]);
    }

    #[\Override]
    protected function hide(random $random): void {
        // The order of the words in the text and the list of wrong words give the answer away: mix all of them.
        $gaps = $this->words('textField');
        $words = $random->shuffle(array_merge($gaps, $this->words('distractors')));
        $next = 0;
        $this->params->textField = preg_replace_callback(self::GAP, function () use ($words, &$next) {
            return '*' . $words[$next++] . '*';
        }, (string) ($this->params->textField ?? ''));
        $rest = array_slice($words, count($gaps));
        $this->params->distractors = implode(' ', array_map(fn($word) => '*' . $word . '*', $rest));
    }

    #[\Override]
    protected function mark(string $response): array {
        $words = array_map([self::class, 'text'], $this->words('textField'));
        $parts = $response === '' ? [] : explode(self::SEPARATOR, $response);
        $points = 0;
        foreach ($words as $key => $word) {
            $points += isset($parts[$key]) && self::text($parts[$key]) === $word ? 1 : 0;
        }
        return [$points, max(1, count($words))];
    }

    #[\Override]
    public function pattern(): array {
        return [implode(self::SEPARATOR, $this->words('textField'))];
    }

    #[\Override]
    public function prompt(): string {
        $text = preg_replace(self::GAP, ' __________ ', (string) ($this->params->textField ?? ''));
        return trim(self::text($this->params->taskDescription ?? '') . "\n" . self::text($text));
    }

    #[\Override]
    public function options(): array {
        $words = array_map([self::class, 'text'], array_merge($this->words('textField'), $this->words('distractors')));
        \core_collator::asort($words);
        return array_combine($words, $words);
    }

    #[\Override]
    public function solutions(): array {
        return array_map([self::class, 'text'], $this->words('textField'));
    }
}
