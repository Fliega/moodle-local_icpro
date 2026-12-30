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
use local_icpro\shield\json_sanitizer;

/**
 * Passes a stored attempt on to the functions that work with results.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class result_listener {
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
        if (!$config->shield || $config->reveal) {
            spaced_rep::learn($cm, $userid, $result['items']);
        }
        if ($config->manual && $open) {
            rubric_grader::queue($cm->id, $userid, $session->id, $attemptid, $open);
        }
        milestones::notify($cm, $userid);
    }
}
