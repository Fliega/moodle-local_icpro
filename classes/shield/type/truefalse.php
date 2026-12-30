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
 * H5P.TrueFalse. A response is "true" or "false".
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class truefalse extends question {
    #[\Override]
    protected function hide(random $random): void {
        // The player reports what was chosen relative to this value, so any fixed one works.
        $this->params->correct = 'true';
        unset($this->params->behaviour->feedbackOnCorrect, $this->params->behaviour->feedbackOnWrong);
    }

    #[\Override]
    protected function mark(string $response): array {
        return [trim($response) === $this->pattern()[0] ? 1 : 0, 1];
    }

    #[\Override]
    public function pattern(): array {
        return [($this->params->correct ?? '') === 'true' ? 'true' : 'false'];
    }

    #[\Override]
    public function prompt(): string {
        return self::text($this->params->question ?? '');
    }

    #[\Override]
    public function options(): array {
        return [
            'true' => self::text($this->params->l10n->trueText ?? 'True'),
            'false' => self::text($this->params->l10n->falseText ?? 'False'),
        ];
    }

    #[\Override]
    public function solutions(): array {
        return [$this->options()[$this->pattern()[0]]];
    }
}
