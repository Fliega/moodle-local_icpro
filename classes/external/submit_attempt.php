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
use local_icpro\local\submission_service;

/**
 * Hand in the answers of an attempt.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submit_attempt extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'token' => new external_value(PARAM_ALPHANUM, 'Token of the session'),
            'submissionid' => new external_value(
                PARAM_ALPHANUMEXT,
                'Id chosen by the browser, so that a repeated request counts once'
            ),
            'statements' => new external_value(PARAM_RAW, 'JSON object with lists of xAPI statements by item'),
            'duration' => new external_value(PARAM_INT, 'Seconds of work', VALUE_DEFAULT, 0),
            'checksum' => new external_value(
                PARAM_ALPHANUM,
                'SHA-256 of the text, empty if the browser has no way to calculate it',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Hand in the answers of an attempt.
     *
     * @param int $cmid
     * @param string $token
     * @param string $submissionid
     * @param string $statements
     * @param int $duration
     * @param string $checksum
     * @return array
     */
    public static function execute(
        int $cmid,
        string $token,
        string $submissionid,
        string $statements,
        int $duration = 0,
        string $checksum = ''
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'token' => $token,
            'submissionid' => $submissionid,
            'statements' => $statements,
            'duration' => $duration,
            'checksum' => $checksum,
        ]);
        [$cm, $config] = self::player($params['cmid']);
        $statements = self::decode($params['statements'], submission_service::MAXSIZE, $params['checksum']);
        if (strlen($params['submissionid']) < 8 || strlen($params['submissionid']) > 64) {
            throw new \invalid_parameter_exception('submissionid');
        }
        $service = new submission_service($cm, $config);
        return (array) $service->submit($params['token'], $params['submissionid'], (object) $statements, $params['duration']);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'stored, hidden or preview'),
            'raw' => new external_value(PARAM_INT, 'Points'),
            'max' => new external_value(PARAM_INT, 'Highest possible points'),
            'scaled' => new external_value(PARAM_FLOAT, 'Result from 0 to 1'),
            'left' => new external_value(PARAM_INT, 'Attempts left, -1 without a limit'),
            'waiting' => new external_value(PARAM_INT, 'Answers that a teacher has to grade'),
        ]);
    }
}
