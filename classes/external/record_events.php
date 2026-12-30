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
use core_external\external_single_structure;
use core_external\external_value;
use local_icpro\analytics\telemetry;
use local_icpro\local\session;

/**
 * Store events of the player: learning events and those of the exam mode.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_events extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'token' => new external_value(PARAM_ALPHANUM, 'Token of the session'),
            'events' => new external_value(PARAM_RAW, 'JSON list of events'),
            'checksum' => new external_value(
                PARAM_ALPHANUM,
                'SHA-256 of the text, empty if the browser has no way to calculate it',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Store events of the player: learning events and those of the exam mode.
     *
     * @param int $cmid
     * @param string $token
     * @param string $events
     * @param string $checksum
     * @return array
     */
    public static function execute(int $cmid, string $token, string $events, string $checksum = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'token' => $token,
            'events' => $events,
            'checksum' => $checksum,
        ]);
        [, $config] = self::player($params['cmid']);
        $events = self::decode($params['events'], telemetry::MAXSIZE, $params['checksum']);
        $row = session::by_token($params['cmid'], $params['token']);
        return ['stored' => telemetry::record($config, $row, (array) $events)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'stored' => new external_value(PARAM_INT, 'Number of stored events'),
        ]);
    }
}
