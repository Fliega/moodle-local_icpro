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
use local_icpro\local\session;

/**
 * Keep the state of the player, so that work can go on after a reload.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_state extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'token' => new external_value(PARAM_ALPHANUM, 'Token of the session'),
            'state' => new external_value(PARAM_RAW, 'JSON object with the state of each item'),
            'checksum' => new external_value(
                PARAM_ALPHANUM,
                'SHA-256 of the text, empty if the browser has no way to calculate it',
                VALUE_DEFAULT,
                ''
            ),
            'page' => new external_value(PARAM_ALPHANUM, 'Name of the window', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Keep the state of the player, so that work can go on after a reload.
     *
     * @param int $cmid
     * @param string $token
     * @param string $state
     * @param string $checksum
     * @param string $page
     * @return array
     */
    public static function execute(
        int $cmid,
        string $token,
        string $state,
        string $checksum = '',
        string $page = ''
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'token' => $token,
            'state' => $state,
            'checksum' => $checksum,
            'page' => $page,
        ]);
        self::player($params['cmid']);
        self::decode($params['state'], session::MAXSTATE, $params['checksum']);
        $row = session::by_token($params['cmid'], $params['token']);
        $older = $params['page'] !== '' && $params['page'] !== (string) $row->pageid;
        if ($row->state !== session::OPEN || $older) {
            return ['saved' => false];
        }
        session::save_state($row, $params['state']);
        return ['saved' => true];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Whether it was stored'),
        ]);
    }
}
