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

use local_icpro\shield\type\question;

/**
 * Marks the responses of an attempt with the parameters that never left the server.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class server_grader {
    /** @var string Verb of finished questions. */
    private const VERB = 'http://adlnet.gov/expapi/verbs/answered';

    /**
     * Mark all questions of one H5P.
     *
     * Questions without a response count with no points, so leaving one out of the request does not help.
     *
     * @param \stdClass $params Personalised parameters with the answers.
     * @param string $library
     * @param \stdClass[] $statements Statements of the browser. Only responses are read from them.
     * @return array With raw, max and items (id, title, library, question, response, raw, max).
     */
    public static function grade(\stdClass $params, string $library, array $statements): array {
        $responses = self::responses($statements);
        $result = ['raw' => 0, 'max' => 0, 'items' => []];
        foreach (content_tree::nodes($params, $library) as $index => $node) {
            $key = $node->id;
            $question = question::create($node->library, $node->params);
            $isopen = in_array($node->library, json_sanitizer::OPEN, true);
            if ((!$question && !$isopen) || ($index && $key === '')) {
                continue;
            }
            $response = $responses[$key] ?? '';
            [$raw, $max] = $question ? $question->grade($response) : [0, 0];
            $result['raw'] += $raw;
            $result['max'] += $max;
            $result['items'][] = (object) [
                'id' => $key,
                'title' => $node->title,
                'library' => $node->library,
                'question' => $question,
                'prompt' => $question ? $question->prompt() : question::text($node->params->taskDescription ?? $node->title),
                'response' => $response,
                'raw' => $raw,
                'max' => $max,
            ];
        }
        return $result;
    }

    /**
     * Responses by sub-content id. Of several for one question the last one counts.
     *
     * @param \stdClass[] $statements
     * @return string[]
     */
    public static function responses(array $statements): array {
        $responses = [];
        foreach ($statements as $statement) {
            $id = $statement->object->id ?? null;
            $response = $statement->result->response ?? null;
            if (is_string($id) && is_scalar($response)) {
                $responses[self::subcontent($id)] = (string) $response;
            }
        }
        return $responses;
    }

    /**
     * Sub-content id in the address of a statement.
     *
     * @param string $id
     * @return string
     */
    public static function subcontent(string $id): string {
        return preg_match('/[?&]subContentId=([\w-]{1,64})/', $id, $matches) ? $matches[1] : '';
    }

    /**
     * Statements with the marks of the server, in the form the H5P activity stores.
     *
     * @param array $result Of grade().
     * @param int $contextid
     * @param \stdClass $agent Actor in xAPI format.
     * @param int $duration Seconds.
     * @param string $title
     * @param bool $withpattern Whether right answers go into the statements.
     * @return \stdClass[] The statement of the whole attempt first.
     */
    public static function statements(
        array $result,
        int $contextid,
        \stdClass $agent,
        int $duration,
        string $title,
        bool $withpattern
    ): array {
        $statements = [];
        $items = $result['items'];
        if (count($items) !== 1 || $items[0]->id !== '') {
            $definition = ['interactionType' => 'compound', 'description' => ['en-US' => $title]];
            $statements[] = self::statement($contextid, '', $agent, $definition, $result['raw'], $result['max'], '', $duration);
        }
        foreach ($items as $item) {
            $definition = ['description' => ['en-US' => $item->prompt]];
            $response = $item->response;
            if ($withpattern && $item->question) {
                $definition += self::definition($item);
            } else {
                // The report of the activity needs a pattern for the other types and would show every choice as wrong.
                $definition['interactionType'] = 'long-fill-in';
                $response = $item->question ? $item->question->readable($response) : $response;
            }
            $seconds = $item->id === '' ? $duration : 0;
            $statements[] = self::statement(
                $contextid,
                $item->id,
                $agent,
                $definition,
                $item->raw,
                $item->max,
                $response,
                $seconds
            );
        }
        return $statements;
    }

    /**
     * Description of a question for the report of the H5P activity.
     *
     * @param \stdClass $item
     * @return array
     */
    private static function definition(\stdClass $item): array {
        $types = [
            'H5P.MultiChoice' => 'choice', 'H5P.MarkTheWords' => 'choice', 'H5P.TrueFalse' => 'true-false',
            'H5P.Blanks' => 'fill-in', 'H5P.DragText' => 'fill-in',
        ];
        $definition = ['interactionType' => $types[$item->library] ?? 'other'];
        if ($definition['interactionType'] === 'choice') {
            $definition['choices'] = [];
            foreach ($item->question->options() as $id => $text) {
                $definition['choices'][] = ['id' => (string) $id, 'description' => ['en-US' => $text]];
            }
        }
        $definition['correctResponsesPattern'] = $item->question->pattern();
        return $definition;
    }

    /**
     * One statement.
     *
     * @param int $contextid
     * @param string $id
     * @param \stdClass $agent
     * @param array $definition
     * @param int $raw
     * @param int $max
     * @param string $response
     * @param int $duration
     * @return \stdClass
     */
    private static function statement(
        int $contextid,
        string $id,
        \stdClass $agent,
        array $definition,
        int $raw,
        int $max,
        string $response,
        int $duration
    ): \stdClass {
        global $CFG;
        $address = \core_xapi\iri::generate($contextid . ($id === '' ? '' : '?subContentId=' . $id), 'activity');
        $definition['type'] = 'http://adlnet.gov/expapi/activities/cmi.interaction';
        $statement = [
            'actor' => $agent,
            'verb' => ['id' => self::VERB, 'display' => ['en-US' => 'answered']],
            'object' => ['id' => $address, 'objectType' => 'Activity', 'definition' => $definition],
            'result' => [
                'score' => ['min' => 0, 'max' => $max, 'raw' => $raw, 'scaled' => $max ? round($raw / $max, 4) : 0],
                'completion' => true,
                'success' => $max > 0 && $raw === $max,
                'duration' => 'PT' . max(0, $duration) . 'S',
                'response' => $response,
            ],
            'context' => ['contextActivities' => ['category' => [
                ['id' => $CFG->wwwroot . '/local/icpro', 'objectType' => 'Activity'],
            ]]],
        ];
        return json_decode(json_encode($statement, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
