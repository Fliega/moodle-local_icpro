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

namespace local_icpro\local;

use local_icpro\analytics\spaced_rep;
use local_icpro\gradebook\rubric_grader;
use local_icpro\shield\content_tree;
use local_icpro\shield\json_sanitizer;
use local_icpro\shield\type\question;

/**
 * Passes a stored attempt on to the functions that work with results.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class result_listener {
    /** @var int Answers to one question that count in one request. */
    private const TRIES = 5;

    /**
     * Number of answers that a teacher has to grade.
     *
     * @param array $items Marked questions.
     * @return int
     */
    public static function count_open(array $items): int {
        return count(array_filter($items, fn($item) => in_array($item->library, json_sanitizer::OPEN, true)));
    }

    /**
     * Single questions were answered before the whole H5P is finished, for example in a video: they count for milestones at
     * once. The server marks them, the points of the browser are not read.
     *
     * @param \stdClass $config
     * @param \stdClass $session
     * @param \stdClass[] $events With subcontent and response.
     */
    public static function parts_answered(\stdClass $config, \stdClass $session, array $events): void {
        $responses = [];
        foreach ($events as $event) {
            if (is_string($event->subcontent ?? null) && is_scalar($event->response ?? null)) {
                $responses[$event->subcontent][] = \core_text::substr(fix_utf8((string) $event->response), 0, 10000);
            }
        }
        if (!$responses || $session->state === session::DONE) {
            return;
        }
        [$course, $cm] = get_course_and_cm_from_cmid($session->cmid);
        if (session::attempts_left($config, (int) $cm->instance, (int) $session->userid) === 0) {
            return;
        }
        $changed = false;
        foreach (array_keys($session->items) as $number) {
            $content = session::content($config, $session, $number);
            foreach (content_tree::nodes($content->params, $content->library) as $node) {
                $question = $node->id !== '' && isset($responses[$node->id])
                    ? question::create($node->library, $node->params) : null;
                foreach ($question ? array_slice($responses[$node->id], -self::TRIES) : [] as $response) {
                    [$raw, $max] = $question->grade($response);
                    if ($max > 0) {
                        milestones::reached((int) $session->cmid, (int) $session->userid, $node->id, $raw / $max);
                        $changed = true;
                    }
                }
            }
        }
        if ($changed) {
            milestones::notify(get_fast_modinfo($course)->get_cm($session->cmid), (int) $session->userid);
        }
    }

    /**
     * An attempt was stored.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param \stdClass $config
     * @param \stdClass $session
     * @param array $result Of the submission service.
     * @param int $attemptid
     */
    public static function handle(
        \cm_info $cm,
        int $userid,
        \stdClass $config,
        \stdClass $session,
        array $result,
        int $attemptid
    ): void {
        milestones::reached($cm->id, $userid, '', $result['max'] ? $result['raw'] / $result['max'] : 0);
        $open = [];
        foreach ($result['items'] as $item) {
            if ($item->max && $item->id !== '') {
                milestones::reached($cm->id, $userid, $item->id, $item->raw / $item->max);
            }
            if (in_array($item->library, json_sanitizer::OPEN, true)) {
                $open[] = $item;
            }
        }
        // Cards show the right answer, so they wait for permission in a protected activity.
        if ((!$config->shield || $config->reveal) && !submission_service::is_grade_hidden($cm, $userid)) {
            spaced_rep::learn($cm, $userid, $result['items']);
        }
        if ($config->manual && $open) {
            rubric_grader::queue($cm->id, $userid, $session->id, $attemptid, $open);
            rubric_grader::update_gradebook($cm, $userid, $attemptid);
        }
        milestones::notify($cm, $userid);
    }
}
