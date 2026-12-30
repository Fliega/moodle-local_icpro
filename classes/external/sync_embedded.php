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
use local_icpro\gradebook\embedded_sync;
use local_icpro\local\submission_service;

/**
 * Store the result of an H5P that is embedded in a page, book, lesson or label.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_embedded extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'url' => new external_value(PARAM_LOCALURL, 'Address of the package'),
            'statements' => new external_value(PARAM_RAW, 'JSON list of xAPI statements, the one of the whole content first'),
            'checksum' => new external_value(
                PARAM_ALPHANUM,
                'SHA-256 of the text, empty if the browser has no way to calculate it',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Store the result of an H5P that is embedded in a page, book, lesson or label.
     *
     * @param int $cmid
     * @param string $url
     * @param string $statements
     * @param string $checksum
     * @return array
     */
    public static function execute(int $cmid, string $url, string $statements, string $checksum = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'url' => $url,
            'statements' => $statements,
            'checksum' => $checksum,
        ]);
        $cm = self::module($params['cmid'], '', '');
        $statements = self::decode($params['statements'], submission_service::MAXSIZE, $params['checksum']);
        return embedded_sync::store($cm, $params['url'], array_values(array_filter((array) $statements, 'is_object')));
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'stored' => new external_value(PARAM_BOOL, 'Whether the result counts'),
            'done' => new external_value(PARAM_INT, 'Finished items'),
            'total' => new external_value(PARAM_INT, 'Items in the activity'),
        ]);
    }
}
