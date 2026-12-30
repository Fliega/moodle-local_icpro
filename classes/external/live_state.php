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

namespace local_icpro\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_icpro\live\session_manager;

/**
 * Current state of a live round.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class live_state extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'liveid' => new external_value(PARAM_INT, 'Live round'),
            'host' => new external_value(PARAM_BOOL, 'Whether the screen in the room asks', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Current state of a live round.
     *
     * @param int $liveid
     * @param bool $host
     * @return array
     */
    public static function execute(int $liveid, bool $host = false): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'liveid' => $liveid,
            'host' => $host,
        ]);
        global $USER;
        $live = session_manager::get($params['liveid']);
        $host = $params['host'];
        self::module($live->cmid, $host ? 'local/icpro:hostlive' : 'local/icpro:joinlive');
        if ($host && $live->hostid !== (int) $USER->id) {
            throw new \moodle_exception('error_livehost', 'local_icpro');
        }
        $state = session_manager::public_state($live);
        $own = $host ? session_manager::host_state($live) : session_manager::player_state($live, $USER->id);
        if (!$host && !$own['joined']) {
            // Questions are for people who take part.
            $state = ['text' => '', 'options' => [], 'correct' => []] + $state;
        }
        return $state + $own;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_INT, '0 lobby, 1 question, 2 answer, 3 podium, 4 ended'),
            'position' => new external_value(PARAM_INT, 'Number of the question, from 0'),
            'count' => new external_value(PARAM_INT, 'Number of questions'),
            'seconds' => new external_value(PARAM_INT, 'Time for each question'),
            'left' => new external_value(PARAM_INT, 'Seconds left'),
            'text' => new external_value(PARAM_RAW, 'Question as plain text'),
            'options' => new external_multiple_structure(new external_value(PARAM_RAW, 'Option as plain text')),
            'single' => new external_value(PARAM_BOOL, 'Whether one option is right'),
            'correct' => new external_multiple_structure(new external_value(PARAM_INT, 'Position of a right option')),
            'players' => new external_value(PARAM_INT, 'People in the round', VALUE_OPTIONAL),
            'answered' => new external_value(PARAM_INT, 'Answers, or whether the person has answered', VALUE_OPTIONAL),
            'votes' => new external_multiple_structure(new external_value(PARAM_INT, 'Votes'), 'By option', VALUE_OPTIONAL),
            'ranking' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Player'),
                'name' => new external_value(PARAM_RAW, 'Chosen name as plain text'),
                'score' => new external_value(PARAM_INT, 'Points'),
            ]), 'Best players', VALUE_OPTIONAL),
            'joined' => new external_value(PARAM_BOOL, 'Whether the person takes part', VALUE_OPTIONAL),
            'points' => new external_value(PARAM_INT, 'Points of this question', VALUE_OPTIONAL),
            'score' => new external_value(PARAM_INT, 'Points of the round', VALUE_OPTIONAL),
            'rank' => new external_value(PARAM_INT, 'Place', VALUE_OPTIONAL),
        ]);
    }
}
