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

namespace local_icpro\live;

use local_icpro\shield\content_tree;
use local_icpro\shield\type\question;

/**
 * Finds questions with options in an H5P, for live rounds.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_source {
    /** @var int Options that fit on a phone. */
    private const MAXOPTIONS = 6;

    /** @var int Questions of one round. */
    private const MAXQUESTIONS = 100;

    /**
     * Questions of an H5P.
     *
     * @param \stdClass $params
     * @param string $library
     * @return array[] With text, options and correct (positions).
     */
    public static function find(\stdClass $params, string $library): array {
        $questions = [];
        foreach (content_tree::nodes($params, $library) as $node) {
            if ($node->library === 'H5P.MultiChoice') {
                $answers = array_values((array) ($node->params->answers ?? []));
                $options = array_map(fn($answer) => question::text($answer->text ?? ''), $answers);
                $correct = array_keys(array_filter($answers, fn($answer) => !empty($answer->correct)));
                $questions[] = self::question($node->params->question ?? '', $options, $correct);
            } else if ($node->library === 'H5P.TrueFalse') {
                $texts = $node->params->l10n ?? new \stdClass();
                $options = [$texts->trueText ?? get_string('true', 'local_icpro'),
                    $texts->falseText ?? get_string('false', 'local_icpro')];
                $right = ($node->params->correct ?? 'true') === 'true' ? 0 : 1;
                $questions[] = self::question($node->params->question ?? '', $options, [$right]);
            } else if ($node->library === 'H5P.SingleChoiceSet') {
                foreach ((array) ($node->params->choices ?? []) as $choice) {
                    // The first answer is the right one; the content type mixes them, and so does this.
                    $options = array_map(fn($text) => question::text($text), array_values((array) ($choice->answers ?? [])));
                    $first = $options[0] ?? '';
                    sort($options);
                    $questions[] = self::question($choice->question ?? '', $options, [(int) array_search($first, $options, true)]);
                }
            }
        }
        return array_slice(array_values(array_filter($questions)), 0, self::MAXQUESTIONS);
    }

    /**
     * One question, or null when it does not fit.
     *
     * @param mixed $text
     * @param string[] $options
     * @param int[] $correct
     * @return array|null
     */
    private static function question($text, array $options, array $correct): ?array {
        $text = question::text($text);
        $count = count($options);
        return $text !== '' && $correct && $count > 1 && $count <= self::MAXOPTIONS
            ? ['text' => $text, 'options' => $options, 'correct' => array_values($correct)] : null;
    }
}
