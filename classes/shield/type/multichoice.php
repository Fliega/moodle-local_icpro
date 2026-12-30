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
 * H5P.MultiChoice. A response is a list of positions in the original order.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class multichoice extends question {
    /**
     * Whether only one option can be chosen.
     *
     * @return bool
     */
    public function is_single(): bool {
        $type = $this->behaviour('type', 'auto');
        return $type === 'single' || ($type !== 'multi' && count($this->correct_ids()) === 1);
    }

    /**
     * Positions of right options.
     *
     * @return int[]
     */
    private function correct_ids(): array {
        return array_keys(array_filter((array) ($this->params->answers ?? []), fn($answer) => !empty($answer->correct)));
    }

    #[\Override]
    protected function hide(random $random): void {
        $this->params->behaviour->type = $this->is_single() ? 'single' : 'multi';
        foreach ((array) ($this->params->answers ?? []) as $answer) {
            // The same for all of them. With none, H5P would take an empty question for a right answer and show it as done.
            $answer->correct = true;
            $answer->tipsAndFeedback = new \stdClass();
            unset($answer->weight);
        }
    }

    #[\Override]
    protected function mark(string $response): array {
        $correct = $this->correct_ids();
        $all = array_keys((array) ($this->params->answers ?? []));
        $chosen = [];
        foreach (self::split($response) as $part) {
            if (ctype_digit($part) && in_array((int) $part, $all, true)) {
                $chosen[(int) $part] = true;
            }
        }
        $chosen = array_keys($chosen);
        $single = $this->is_single();
        if ($single && count($chosen) > 1) {
            // The page allows one choice only.
            return [0, 1];
        }
        $right = count(array_intersect($chosen, $correct));
        $points = max(0, $right - (count($chosen) - $right));
        if (!$chosen && !$correct) {
            $points = 1;
        }
        $total = max(1, count($correct));
        if ($this->behaviour('singlePoint')) {
            return [100 * $points / $total >= (float) $this->behaviour('passPercentage', 100) ? 1 : 0, 1];
        }
        return [$points, $single ? 1 : $total];
    }

    #[\Override]
    public function pattern(): array {
        return [implode(self::SEPARATOR, $this->correct_ids())];
    }

    #[\Override]
    public function prompt(): string {
        return self::text($this->params->question ?? '');
    }

    #[\Override]
    public function options(): array {
        return array_map(fn($answer) => self::text($answer->text ?? ''), (array) ($this->params->answers ?? []));
    }

    #[\Override]
    public function solutions(): array {
        return array_values(array_intersect_key($this->options(), array_flip($this->correct_ids())));
    }
}
