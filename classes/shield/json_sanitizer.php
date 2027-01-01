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

use local_icpro\local\config;
use local_icpro\local\random;
use local_icpro\shield\type\question;

/**
 * Changes the parameters of an H5P before they leave the server.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class json_sanitizer {
    /** @var string[] Types that only hold others. */
    private const CONTAINERS = ['H5P.QuestionSet', 'H5P.Column'];

    /** @var string[] Types without answers. */
    private const PASSIVE = ['H5P.AdvancedText', 'H5P.Text', 'H5P.Image', 'H5P.Video', 'H5P.Audio', 'H5P.Link', 'H5P.Table',
        'H5P.Accordion'];

    /** @var string[] Types without answers of their own that cannot be protected, but whose questions can be converted. */
    private const FRAMES = ['H5P.CoursePresentation', 'H5P.InteractiveVideo', 'H5P.InteractiveBook', 'H5P.BranchingScenario',
        'H5P.Shape', 'H5P.Nil'];

    /** @var string[] Types a person has to grade. */
    public const OPEN = ['H5P.Essay', 'H5P.AudioRecorder', 'H5P.DocumentationTool'];

    /**
     * Libraries inside of an H5P whose answers cannot be hidden.
     *
     * @param mixed $params
     * @param string $library
     * @return string[]
     */
    public static function unsupported($params, string $library): array {
        $problems = [];
        $questions = 0;
        foreach (content_tree::nodes($params, $library) as $node) {
            $isquestion = question::create($node->library, $node->params) !== null || in_array($node->library, self::OPEN, true);
            $questions += (int) $isquestion;
            if (
                !$isquestion && !in_array($node->library, self::PASSIVE, true)
                    && !in_array($node->library, self::CONTAINERS, true)
            ) {
                $problems[$node->library] = $node->library;
            }
        }
        if (!$questions && !$problems) {
            $problems[] = $library;
        }
        return array_values($problems);
    }

    /**
     * Whether a content type only shows something or holds others, so that it has no answers.
     *
     * @param string $library
     * @return bool
     */
    public static function is_passive(string $library): bool {
        return in_array($library, [...self::PASSIVE, ...self::CONTAINERS, ...self::FRAMES], true);
    }

    /**
     * Put the numbers of an attempt into the parameters. This is the version the server marks with.
     *
     * @param \stdClass $params Changed in place.
     * @param string $library
     * @param \stdClass $config
     * @param int $seed
     */
    public static function personalise(\stdClass $params, string $library, \stdClass $config, int $seed): void {
        if ($config->formulas) {
            (new formula_engine($seed))->apply($params, $library);
        }
    }

    /**
     * Version of the parameters for the browser.
     *
     * @param \stdClass $params Changed in place.
     * @param string $library
     * @param \stdClass $config
     * @param int $seed
     */
    public static function for_browser(\stdClass $params, string $library, \stdClass $config, int $seed): void {
        self::personalise($params, $library, $config, $seed);
        self::force_buttons($params, $library, $config);
        if (!$config->shield) {
            return;
        }
        $unsupported = self::unsupported($params, $library);
        if ($unsupported) {
            throw new \moodle_exception('error_shieldtype', 'local_icpro', '', implode(', ', $unsupported));
        }
        foreach (content_tree::nodes($params, $library) as $index => $node) {
            $question = question::create($node->library, $node->params);
            if ($question) {
                $question->strip(new random($seed, 'shield/' . ($node->id ?: $index)));
            } else if ($node->library === 'H5P.QuestionSet') {
                self::hide_results($node->params);
            } else if (in_array($node->library, self::OPEN, true)) {
                self::hide_essay($node->params);
            }
        }
    }

    /**
     * Results of a question set: the browser does not know them.
     *
     * @param \stdClass $params
     */
    private static function hide_results(\stdClass $params): void {
        $params->override = (object) ['checkButton' => false, 'showSolutionButton' => 'off', 'retryButton' => 'off'];
        $params->endGame ??= new \stdClass();
        foreach (['showResultPage', 'showSolutionButton', 'showRetryButton', 'showAnimations'] as $name) {
            $params->endGame->$name = false;
        }
        $params->endGame->overallFeedback = [];
        unset($params->endGame->successVideo, $params->endGame->failVideo);
    }

    /**
     * Keywords and sample solution of an essay.
     *
     * @param \stdClass $params
     */
    private static function hide_essay(\stdClass $params): void {
        unset($params->keywords, $params->solution);
        $params->overallFeedback = [];
        $params->behaviour ??= new \stdClass();
        $params->behaviour->enableRetry = false;
        $params->behaviour->ignoreScoring = true;
    }

    /**
     * Switch the buttons for retry and solution on or off everywhere.
     *
     * @param \stdClass $params
     * @param string $library
     * @param \stdClass $config
     */
    private static function force_buttons(\stdClass $params, string $library, \stdClass $config): void {
        foreach (content_tree::nodes($params, $library) as $node) {
            foreach (['retrymode' => 'enableRetry', 'solutionmode' => 'enableSolutionsButton'] as $setting => $name) {
                if ($config->$setting === config::KEEP) {
                    continue;
                }
                $on = $config->$setting === config::FORCE_ON;
                if (isset($node->params->behaviour) && is_object($node->params->behaviour)) {
                    $node->params->behaviour->$name = $on;
                }
                if ($node->library === 'H5P.QuestionSet') {
                    $node->params->override ??= new \stdClass();
                    $node->params->override->{$setting === 'retrymode' ? 'retryButton' : 'showSolutionButton'} = $on ? 'on' : 'off';
                    if (isset($node->params->endGame)) {
                        $node->params->endGame->{$setting === 'retrymode' ? 'showRetryButton' : 'showSolutionButton'} = $on;
                    }
                }
            }
        }
    }
}
