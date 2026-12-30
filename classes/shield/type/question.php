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
 * A question type of H5P whose answers the server knows how to hide and to mark.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class question {
    /** @var string Separator of answers in xAPI. */
    protected const SEPARATOR = '[,]';

    /** @var int Longest answer that is read, in characters. */
    private const MAXRESPONSE = 20000;

    /** @var array Classes by library. */
    private const TYPES = [
        'H5P.MultiChoice' => multichoice::class,
        'H5P.TrueFalse' => truefalse::class,
        'H5P.Blanks' => blanks::class,
        'H5P.DragText' => dragtext::class,
        'H5P.MarkTheWords' => markthewords::class,
        'H5P.DragQuestion' => dragquestion::class,
    ];

    /**
     * Constructor.
     *
     * @param \stdClass $params
     */
    final public function __construct(
        /** @var \stdClass Parameters of the content, with the answers. */
        protected \stdClass $params
    ) {
        $this->params->behaviour ??= new \stdClass();
    }

    /**
     * Question for a library, or null for other types.
     *
     * @param string $library
     * @param mixed $params
     * @return question|null
     */
    public static function create(string $library, $params): ?question {
        $class = self::TYPES[$library] ?? null;
        return $class && is_object($params) ? new $class($params) : null;
    }

    /**
     * Remove everything from the parameters that tells the answer.
     *
     * @param random $random
     */
    final public function strip(random $random): void {
        $this->hide($random);
        $behaviour = $this->params->behaviour;
        foreach (
            ['enableRetry', 'enableSolutionsButton', 'enableCheckButton', 'autoCheck', 'showScorePoints',
                'instantFeedback', 'enableScoreExplanation', 'confirmCheckDialog', 'confirmRetryDialog'] as $name
        ) {
            $behaviour->$name = false;
        }
        $this->params->overallFeedback = [];
    }

    /**
     * Mark a response.
     *
     * @param string $response In the format of the content type.
     * @return int[] Points and highest possible points.
     */
    final public function grade(string $response): array {
        [$raw, $max] = $this->mark(\core_text::substr($response, 0, self::MAXRESPONSE));
        return [max(0, min($raw, $max)), $max];
    }

    /**
     * Remove the answers of this type.
     *
     * @param random $random
     */
    abstract protected function hide(random $random): void;

    /**
     * Mark a response of this type.
     *
     * @param string $response
     * @return int[]
     */
    abstract protected function mark(string $response): array;

    /**
     * Right answers in the format of xAPI.
     *
     * @return string[]
     */
    abstract public function pattern(): array;

    /**
     * Task as plain text, with gaps shown as lines.
     *
     * @return string
     */
    abstract public function prompt(): string;

    /**
     * Things to choose from, by the id that responses use. Empty when the learner writes.
     *
     * @return string[]
     */
    public function options(): array {
        return [];
    }

    /**
     * Right answers as plain text, one per gap or choice.
     *
     * @return string[]
     */
    abstract public function solutions(): array;

    /**
     * A response as people read it.
     *
     * @param string $response
     * @return string
     */
    public function readable(string $response): string {
        $options = $this->options();
        $parts = array_filter(self::split($response), fn($part) => $part !== '');
        return implode(', ', array_map(fn($part) => $options[$part] ?? $part, $parts));
    }

    /**
     * Parts of a response.
     *
     * @param string $response
     * @return string[]
     */
    protected static function split(string $response): array {
        return $response === '' ? [] : array_map('trim', explode(self::SEPARATOR, $response));
    }

    /**
     * Plain text of HTML from an author.
     *
     * @param mixed $html
     * @return string
     */
    public static function text($html): string {
        if (!is_scalar($html)) {
            return '';
        }
        // Only real tags: a "<" in front of a digit or a blank belongs to the text.
        $text = preg_replace('~<(br|/p|/div|/li)\b[^>]*>~i', ' ', (string) $html);
        $text = preg_replace('~</?[a-z!][^>]*>~i', '', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? '');
    }

    /**
     * Value of a behaviour.
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    protected function behaviour(string $name, $default = false) {
        return $this->params->behaviour->$name ?? $default;
    }
}
