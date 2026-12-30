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
use local_icpro\local\config;
use local_icpro\local\lockdown;

/**
 * Check the configuration key of Safe Exam Browser.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_seb extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'url' => new external_value(PARAM_URL, 'Address of the page'),
            'hash' => new external_value(PARAM_ALPHANUM, 'Hash that the browser gives'),
        ]);
    }

    /**
     * Check the configuration key of Safe Exam Browser.
     *
     * @param int $cmid
     * @param string $url
     * @param string $hash
     * @return array
     */
    public static function execute(int $cmid, string $url, string $hash): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'url' => $url,
            'hash' => $hash,
        ]);
        $cm = self::module($params['cmid'], 'mod/h5pactivity:view');
        return ['allowed' => lockdown::verify_key(config::get($cm->id), $params['url'], $params['hash'])];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'allowed' => new external_value(PARAM_BOOL, 'Whether the key belongs to the activity'),
        ]);
    }
}
