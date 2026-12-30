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
 * H5P.Blanks. A response is the text of each gap in order.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class blanks extends question {
    /** @var string Text between two asterisks. */
    private const GAP = '/\*([^*]+)\*/u';

    /**
     * Accepted texts of each gap.
     *
     * @return string[][]
     */
    private function gaps(): array {
        $gaps = [];
        foreach ((array) ($this->params->questions ?? []) as $line) {
            preg_match_all(self::GAP, (string) $line, $matches);
            foreach ($matches[1] as $content) {
                // Tags first, else the "/" of a closing tag would separate alternatives.
                $content = preg_replace('~</?[a-z]*\d?>~i', '', $content);
                $words = explode('/', explode(':', $content, 2)[0]);
                $gaps[] = array_map(fn($word) => self::normal($word), $words);
            }
        }
        return $gaps;
    }

    /**
     * A word without entities and outer blanks.
     *
     * @param string $word
     * @return string
     */
    private static function normal(string $word): string {
        $word = html_entity_decode($word, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $word) ?? $word);
    }

    #[\Override]
    protected function hide(random $random): void {
        $lines = (array) ($this->params->questions ?? []);
        $this->params->questions = array_map(fn($line) => preg_replace(self::GAP, '*-*', (string) $line), $lines);
        // Else a gap could count as spelled nearly right.
        $this->params->behaviour->acceptSpellingErrors = false;
        $this->params->behaviour->showSolutionsRequiresInput = false;
    }

    #[\Override]
    protected function mark(string $response): array {
        $gaps = $this->gaps();
        $parts = $response === '' ? [] : explode(self::SEPARATOR, $response);
        $points = 0;
        foreach ($gaps as $key => $accepted) {
            $points += $this->is_accepted(self::normal($parts[$key] ?? ''), $accepted) ? 1 : 0;
        }
        return [$points, max(1, count($gaps))];
    }

    /**
     * Whether a text is one of the accepted ones.
     *
     * @param string $given
     * @param string[] $accepted
     * @return bool
     */
    private function is_accepted(string $given, array $accepted): bool {
        if (!$this->behaviour('caseSensitive', true)) {
            $given = \core_text::strtolower($given);
            $accepted = array_map([\core_text::class, 'strtolower'], $accepted);
        }
        if (in_array($given, $accepted, true)) {
            return true;
        }
        $number = self::number($given);
        foreach ($accepted as $word) {
            $target = self::number($word);
            if ($number !== null && $target !== null && abs($number - $target) <= 1e-9 * max(1, abs($target))) {
                // Both "2,50" and "2.5" are the same number.
                return true;
            }
            if ($this->behaviour('acceptSpellingErrors') && $target === null && self::nearly_same($given, $word)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Number in a text with a point or a comma, or null.
     *
     * @param string $text
     * @return float|null
     */
    private static function number(string $text): ?float {
        $text = str_replace(["\u{2212}", ','], ['-', '.'], $text);
        return preg_match('/^[+-]?\d{1,30}(\.\d{1,30})?$|^[+-]?\.\d{1,30}$/', $text) ? (float) $text : null;
    }

    /**
     * Small spelling errors, with the limits of the content type.
     *
     * @param string $given
     * @param string $word
     * @return bool
     */
    private static function nearly_same(string $given, string $word): bool {
        $length = \core_text::strlen($word);
        if ($length <= 3 || abs(\core_text::strlen($given) - $length) > 2 || $length > 200) {
            return false;
        }
        return self::distance($given, $word) <= ($length > 9 ? 2 : 1);
    }

    /**
     * Number of letters to add, remove, replace or swap.
     *
     * @param string $from
     * @param string $to
     * @return int
     */
    private static function distance(string $from, string $to): int {
        $a = mb_str_split($from);
        $b = mb_str_split($to);
        $rows = [range(0, count($b))];
        foreach ($a as $i => $lettera) {
            $rows[$i + 1] = [$i + 1];
            foreach ($b as $j => $letterb) {
                $cost = $lettera === $letterb ? 0 : 1;
                $value = min($rows[$i][$j + 1] + 1, $rows[$i + 1][$j] + 1, $rows[$i][$j] + $cost);
                if ($i && $j && $lettera === $b[$j - 1] && $a[$i - 1] === $letterb) {
                    $value = min($value, $rows[$i - 1][$j - 1] + 1);
                }
                $rows[$i + 1][$j + 1] = $value;
            }
        }
        return $rows[count($a)][count($b)];
    }

    #[\Override]
    public function pattern(): array {
        $case = $this->behaviour('caseSensitive', true) ? 'true' : 'false';
        return ['{case_matters=' . $case . '}' . implode(self::SEPARATOR, array_column($this->gaps(), 0))];
    }

    #[\Override]
    public function prompt(): string {
        $lines = (array) ($this->params->questions ?? []);
        $lines = array_map(fn($line) => self::text(preg_replace(self::GAP, ' __________ ', (string) $line)), $lines);
        return trim(self::text($this->params->text ?? '') . "\n" . implode("\n", $lines));
    }

    #[\Override]
    public function solutions(): array {
        return array_map(fn($words) => implode(' / ', $words), $this->gaps());
    }
}
