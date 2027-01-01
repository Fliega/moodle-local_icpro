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
 * H5P.DragQuestion. A response is a list of pairs "zone[.]element".
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dragquestion extends question {
    /**
     * Drop zones of the task.
     *
     * @return \stdClass[]
     */
    private function zones(): array {
        return (array) ($this->params->question->task->dropZones ?? []);
    }

    /**
     * Elements of the task, draggable or not.
     *
     * @return \stdClass[]
     */
    private function elements(): array {
        return (array) ($this->params->question->task->elements ?? []);
    }

    /**
     * Right zones of each element.
     *
     * @return int[][]
     */
    private function correct_zones(): array {
        $correct = [];
        foreach ($this->zones() as $zone => $data) {
            foreach ((array) ($data->correctElements ?? []) as $element) {
                $correct[(int) $element][] = $zone;
            }
        }
        return $correct;
    }

    #[\Override]
    protected function hide(random $random): void {
        $zones = array_map('strval', array_keys($this->zones()));
        $draggable = array_keys(array_filter($this->elements(), fn($element) => !empty($element->dropZones)));
        foreach ($this->zones() as $zone) {
            // The same for all of them. With none, H5P would show a task without an answer as done.
            $zone->correctElements = array_map('strval', $draggable);
            $zone->tipsAndFeedback = new \stdClass();
        }
        foreach ($this->elements() as $element) {
            if (!empty($element->dropZones)) {
                // An element that fits into one zone only would show where it belongs.
                $element->dropZones = $zones;
            }
        }
    }

    #[\Override]
    protected function mark(string $response): array {
        $correct = $this->correct_zones();
        $elements = $this->elements();
        $right = $wrong = 0;
        $seen = [];
        foreach (self::split($response) as $pair) {
            if (!preg_match('/^(\d{1,4})\[\.\](\d{1,4})$/', $pair, $matches) || isset($seen[$pair])) {
                continue;
            }
            [, $zone, $element] = array_map('intval', $matches);
            // An element that exists once counts only in the first zone named for it. Otherwise a made-up response could put it
            // into all zones and collect every point.
            if (!isset($elements[$element]) || (empty($elements[$element]->multiple) && isset($seen['e' . $element]))) {
                continue;
            }
            $seen[$pair] = $seen['e' . $element] = true;
            if (in_array($zone, $correct[$element] ?? [], true)) {
                $right++;
            } else {
                $wrong++;
            }
        }
        $max = 0;
        foreach ($correct as $element => $zones) {
            $max += isset($elements[$element]) ? (empty($elements[$element]->multiple) ? 1 : count($zones)) : 0;
        }
        if (!$max) {
            return [$right + $wrong ? 0 : 1, 1];
        }
        $points = $this->behaviour('applyPenalties', true) || $this->behaviour('singlePoint') ? max(0, $right - $wrong) : $right;
        return $this->behaviour('singlePoint') ? [$points === $max ? 1 : 0, 1] : [$points, $max];
    }

    #[\Override]
    public function pattern(): array {
        $pairs = [];
        foreach ($this->correct_zones() as $element => $zones) {
            foreach ($zones as $zone) {
                $pairs[] = $zone . '[.]' . $element;
            }
        }
        return [implode(self::SEPARATOR, $pairs)];
    }

    #[\Override]
    public function prompt(): string {
        return self::text($this->params->question->settings->questionTitle ?? get_string('dragtask', 'local_icpro'));
    }

    #[\Override]
    public function options(): array {
        $options = [];
        foreach ($this->zones() as $zone => $data) {
            foreach ($this->elements() as $id => $element) {
                if (!empty($element->dropZones)) {
                    $options[$zone . '[.]' . $id] = self::label($element) . ' -> ' . self::text($data->label ?? ($zone + 1));
                }
            }
        }
        return $options;
    }

    /**
     * Name of an element.
     *
     * @param \stdClass $element
     * @return string
     */
    private static function label(\stdClass $element): string {
        $params = $element->type->params ?? new \stdClass();
        return self::text($params->text ?? $params->alt ?? '');
    }

    #[\Override]
    public function solutions(): array {
        $options = $this->options();
        $pairs = $this->pattern()[0] === '' ? [] : explode(self::SEPARATOR, $this->pattern()[0]);
        return array_map(fn($pair) => $options[$pair] ?? $pair, $pairs);
    }
}
