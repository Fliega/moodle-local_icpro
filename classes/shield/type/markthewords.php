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
 * H5P.MarkTheWords. A response is a list of word positions.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class markthewords extends question {
    /** @var string Signs before a word that do not belong to it. */
    private const BEFORE = '/^[\[({⟨¿¡“"«„]+/u';

    /** @var string Signs after a word that do not belong to it. */
    private const AFTER = '/[",….:;?!\])}⟩»”]+$/u';

    /**
     * Words of the text as the content type counts them.
     *
     * @return string[] With asterisks around right words.
     */
    private function words(): array {
        $words = [];
        // Every tag separates words, also one in the middle of a word.
        foreach (preg_split('~<[^>]*>~', (string) ($this->params->textField ?? '')) as $piece) {
            $piece = html_entity_decode($piece, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            foreach (preg_split('/[\s\x{00A0}]+/u', $piece, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $word = preg_replace(self::AFTER, '', preg_replace(self::BEFORE, '', $word));
                if ($word !== '') {
                    $words[] = $word;
                }
            }
        }
        return $words;
    }

    /**
     * Whether a word is marked as right.
     *
     * @param string $word
     * @return bool
     */
    private static function is_answer(string $word): bool {
        $word = str_replace('**', '', $word);
        return (bool) preg_match('/^\*.+\*.?$/us', $word);
    }

    /**
     * Positions of right words.
     *
     * @return int[]
     */
    private function correct_ids(): array {
        return array_keys(array_filter($this->words(), [self::class, 'is_answer']));
    }

    /**
     * The text without the signs of right words. Two asterisks stand for one that is shown, single ones mark the answers.
     *
     * @return string
     */
    private function unmarked(): string {
        $text = preg_replace('/&(?:#0*42|#x0*2a|ast|midast);/i', '*', (string) ($this->params->textField ?? ''));
        return implode('**', array_map(fn($piece) => str_replace('*', '', $piece), explode('**', $text)));
    }

    #[\Override]
    protected function hide(random $random): void {
        $this->params->textField = $this->unmarked();
        // For the script in assets/bridge.js.
        $this->params->behaviour->icproshield = true;
    }

    #[\Override]
    protected function mark(string $response): array {
        $correct = $this->correct_ids();
        $chosen = array_unique(array_map('intval', array_filter(self::split($response), 'ctype_digit')));
        if (!$correct) {
            return [$chosen ? 0 : 1, 1];
        }
        $right = count(array_intersect($chosen, $correct));
        return [max(0, $right - (count($chosen) - $right)), count($correct)];
    }

    #[\Override]
    public function pattern(): array {
        return [implode(self::SEPARATOR, $this->correct_ids())];
    }

    #[\Override]
    public function prompt(): string {
        return trim(self::text($this->params->taskDescription ?? '') . "\n" . self::text($this->unmarked()));
    }

    #[\Override]
    public function options(): array {
        return array_map(fn($word) => trim($word, '*'), $this->words());
    }

    #[\Override]
    public function solutions(): array {
        return array_values(array_intersect_key($this->options(), array_flip($this->correct_ids())));
    }
}
