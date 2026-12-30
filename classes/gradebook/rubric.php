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

namespace local_icpro\gradebook;

/**
 * Criteria with levels and points.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rubric {
    /** @var int Most criteria. */
    public const MAXCRITERIA = 20;

    /** @var int Most levels of one criterion. */
    public const MAXLEVELS = 10;

    /**
     * Constructor.
     *
     * @param array[] $criteria Each with name and levels; each level with text and points.
     */
    private function __construct(
        /** @var array[] Criteria. */
        private array $criteria
    ) {
    }

    /**
     * Rubric from its stored form. Parts that make no sense are left out.
     *
     * @param string $json
     * @return rubric
     */
    public static function from_json(string $json): rubric {
        $data = json_decode($json, true);
        $criteria = [];
        foreach (array_slice(is_array($data) ? array_values($data) : [], 0, self::MAXCRITERIA) as $row) {
            $levels = [];
            $rows = is_array($row['levels'] ?? null) ? array_values($row['levels']) : [];
            foreach (array_slice($rows, 0, self::MAXLEVELS) as $level) {
                if (is_array($level) && is_numeric($level['points'] ?? null)) {
                    $points = max(0, min(1000, (int) $level['points']));
                    $levels[] = ['text' => self::text($level['text'] ?? '', 500), 'points' => $points];
                }
            }
            $name = self::text($row['name'] ?? '', 255);
            if ($name !== '' && count($levels) > 1) {
                usort($levels, fn($a, $b) => $a['points'] <=> $b['points']);
                $criteria[] = ['name' => $name, 'levels' => $levels];
            }
        }
        return new self($criteria);
    }

    /**
     * Rubric from lines such as "Pronunciation | hard to follow = 0 | mostly clear = 3 | clear = 5".
     *
     * @param string $text
     * @return rubric
     */
    public static function from_text(string $text): rubric {
        $rows = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $parts = array_map('trim', explode('|', $line));
            $row = ['name' => array_shift($parts), 'levels' => []];
            foreach ($parts as $part) {
                if (preg_match('/^(.*)=\s*(\d+)$/s', $part, $matches)) {
                    $row['levels'][] = ['text' => trim($matches[1]), 'points' => (int) $matches[2]];
                }
            }
            $rows[] = $row;
        }
        return self::from_json(json_encode($rows, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Lines as from_text() reads them.
     *
     * @return string
     */
    public function to_text(): string {
        return implode("\n", array_map(fn($criterion) => implode(' | ', array_merge(
            [$criterion['name']],
            array_map(fn($level) => $level['text'] . ' = ' . $level['points'], $criterion['levels'])
        )), $this->criteria));
    }

    /**
     * Text of limited length.
     *
     * @param mixed $value
     * @param int $length
     * @return string
     */
    private static function text($value, int $length): string {
        return is_scalar($value) ? \core_text::substr(trim(clean_param((string) $value, PARAM_TEXT)), 0, $length) : '';
    }

    /**
     * Stored form, empty without criteria.
     *
     * @return string
     */
    public function to_json(): string {
        return $this->criteria ? json_encode($this->criteria, JSON_UNESCAPED_UNICODE) : '';
    }

    /**
     * Criteria.
     *
     * @return array[]
     */
    public function criteria(): array {
        return $this->criteria;
    }

    /**
     * Highest possible points.
     *
     * @return int
     */
    public function max(): int {
        return array_sum(array_map(fn($criterion) => end($criterion['levels'])['points'], $this->criteria));
    }

    /**
     * Result of chosen levels.
     *
     * @param int[] $chosen Number of the level by number of the criterion.
     * @return float|null From 0 to 1, or null when a criterion has no level.
     */
    public function scaled(array $chosen): ?float {
        $points = 0;
        foreach ($this->criteria as $number => $criterion) {
            $level = $criterion['levels'][$chosen[$number] ?? -1] ?? null;
            if (!$level) {
                return null;
            }
            $points += $level['points'];
        }
        return $this->max() ? $points / $this->max() : null;
    }
}
