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

namespace local_icpro\analytics;

use local_icpro\local\config;
use local_icpro\local\groups;
use local_icpro\local\lockdown;
use local_icpro\local\session;
use local_icpro\shield\content_tree;
use local_icpro\shield\type\question;

/**
 * What happened in an attempt, step by step.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replay {
    /** @var int Attempts on one page. */
    public const PERPAGE = 50;

    /**
     * Sessions of an activity.
     *
     * @param \cm_info $cm
     * @param int $page
     * @return array Rows and their total number.
     */
    public static function sessions(\cm_info $cm, int $page): array {
        global $DB;
        [$groupsql, $params] = groups::sql($cm, 's.userid');
        $params['cmid'] = $cm->id;
        $from = "FROM {local_icpro_session} s JOIN {user} u ON u.id = s.userid AND u.deleted = 0
                WHERE s.cmid = :cmid AND $groupsql
                      AND (EXISTS (SELECT 1 FROM {local_icpro_telemetry} t WHERE t.sessionid = s.id)
                           OR EXISTS (SELECT 1 FROM {local_icpro_integrity} i WHERE i.sessionid = s.id))";
        $names = \core_user\fields::for_name()->get_sql('u', true)->selects;
        $rows = $DB->get_records_sql("SELECT s.id, s.userid, s.state, s.timecreated, s.timesubmitted,
                   (SELECT COUNT(1) FROM {local_icpro_integrity} i WHERE i.sessionid = s.id AND i.severity > 1) AS incidents
                   $names $from ORDER BY s.timecreated DESC, s.id DESC", $params, $page * self::PERPAGE, self::PERPAGE);
        return [$rows, $DB->count_records_sql("SELECT COUNT(1) $from", $params)];
    }

    /**
     * Steps of one session.
     *
     * @param \cm_info $cm
     * @param int $id
     * @return array With session, answers and steps; each step with at (seconds from the start), kind, text and detail.
     */
    public static function steps(\cm_info $cm, int $id): array {
        global $DB;
        $session = session::by_id($cm->id, $id);
        if (!groups::may_see($cm, (int) $session->userid)) {
            throw new \moodle_exception('error_answer', 'local_icpro');
        }
        $questions = self::questions($session);
        $steps = [];
        foreach ($DB->get_records('local_icpro_telemetry', ['sessionid' => $id], 'timecreated, id') as $row) {
            [$question, $prompt] = $questions[(string) $row->subcontent] ?? [null, ''];
            $detail = (string) $row->response;
            if ($row->verb === 'seeked') {
                $detail = heatmap_engine::clock((int) $row->response) . ' - ' . heatmap_engine::clock((int) $row->mediatime);
            } else if ($row->mediatime !== null) {
                $detail = heatmap_engine::clock((int) $row->mediatime);
            }
            if ($row->verb === 'answered' && $question) {
                // Protected activities get no marks from the browser, so they are calculated here.
                [$row->rawscore, $row->maxscore] = $row->maxscore === null
                    ? $question->grade($detail) : [$row->rawscore, $row->maxscore];
                $detail = $question->readable($detail);
            }
            $steps[] = [
                'at' => max(0, $row->timecreated - $session->timecreated),
                'kind' => 'learning',
                'text' => get_string('verb_' . $row->verb, 'local_icpro'),
                'part' => $prompt,
                'detail' => str_replace('[,]', '; ', $detail),
                'score' => (float) $row->maxscore
                    ? self::points($row->rawscore) . ' / ' . self::points($row->maxscore)
                    : '',
            ];
        }
        foreach ($DB->get_records('local_icpro_integrity', ['sessionid' => $id], 'timecreated, id') as $row) {
            $steps[] = [
                'at' => max(0, $row->timecreated - $session->timecreated),
                'kind' => $row->severity > 1 ? 'incident' : 'notice',
                'text' => isset(lockdown::EVENTS[$row->eventtype]) ? get_string('event_' . $row->eventtype, 'local_icpro') : '',
                'part' => '',
                'detail' => $row->duration ? format_time((int) $row->duration) : '',
                'score' => '',
            ];
        }
        // Sorting keeps the order of steps in the same second.
        usort($steps, fn($a, $b) => $a['at'] <=> $b['at']);
        foreach ($steps as $index => $step) {
            $steps[$index]['clock'] = heatmap_engine::clock((int) $step['at']);
            $steps[$index]['index'] = $index;
        }
        return ['session' => $session, 'steps' => $steps, 'answers' => self::answers($session)];
    }

    /**
     * Questions of a session with the numbers this learner had.
     *
     * @param \stdClass $session
     * @return array[] Question or null and its short text, by sub-content id.
     */
    private static function questions(\stdClass $session): array {
        $list = [];
        $config = config::get((int) $session->cmid);
        try {
            foreach (array_keys((array) $session->items) as $number) {
                $content = session::content($config, $session, $number);
                foreach (content_tree::nodes($content->params, $content->library) as $node) {
                    $question = question::create($node->library, $node->params);
                    $text = $question ? $question->prompt() : question::text($node->title);
                    $list[$node->id] = [$question, $node->id === '' && !$question ? '' : shorten_text($text, 90)];
                }
            }
        } catch (\moodle_exception $e) {
            // The package of an old attempt can be gone. The steps are still worth reading.
            return $list;
        }
        return $list;
    }

    /**
     * What was handed in at the end, question by question.
     *
     * @param \stdClass $session
     * @return array[] With number, prompt, answer, solutions, points and right.
     */
    private static function answers(\stdClass $session): array {
        $rows = [];
        foreach (json_decode((string) $session->result) ?: [] as $index => $item) {
            $rows[] = [
                'number' => $index + 1,
                'prompt' => (string) $item->prompt,
                'answer' => str_replace('[,]', '; ', (string) $item->readable),
                'solutions' => implode('; ', array_filter((array) $item->solutions, 'is_scalar')),
                'points' => $item->max ? self::points($item->raw) . ' / ' . self::points($item->max) : '',
                'right' => $item->max && $item->raw >= $item->max,
            ];
        }
        return $rows;
    }

    /**
     * Points in the number format of the language.
     *
     * @param mixed $value
     * @return string
     */
    private static function points($value): string {
        return format_float((float) $value, 2, true, true);
    }
}
