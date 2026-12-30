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

use core_external\external_api;
use local_icpro\local\config;
use local_icpro\local\lockdown;

/**
 * Checks that the web services of the plugin share.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Activity by its course module id, after the checks for login and visibility.
     *
     * @param int $cmid
     * @param string $capability Needed right, if any.
     * @param string $modulename Expected type, or an empty text for any.
     * @return \cm_info
     */
    protected static function module(int $cmid, string $capability = '', string $modulename = 'h5pactivity'): \cm_info {
        [, $cm] = get_course_and_cm_from_cmid($cmid, $modulename);
        self::validate_context(\context_module::instance($cm->id));
        if (isguestuser()) {
            throw new \require_login_exception('guest');
        }
        if ($capability !== '') {
            require_capability($capability, $cm->context);
        }
        return $cm;
    }

    /**
     * Activity and settings for somebody who works in the player.
     *
     * @param int $cmid
     * @return array With cm_info and the settings.
     */
    protected static function player(int $cmid): array {
        $cm = self::module($cmid, 'mod/h5pactivity:view');
        $config = config::get($cm->id);
        if (!config::needs_player($config)) {
            throw new \moodle_exception('error_disabled', 'local_icpro');
        }
        lockdown::require_browser($config);
        return [$cm, $config];
    }

    /**
     * Decode a JSON object that a browser has sent.
     *
     * @param string $json
     * @param int $limit Most bytes.
     * @param string $checksum SHA-256 of the text, or an empty text when the browser could not calculate it.
     * @return \stdClass|array
     */
    protected static function decode(string $json, int $limit, string $checksum = '') {
        if (strlen($json) > $limit) {
            throw new \moodle_exception('error_toolarge', 'local_icpro');
        }
        if ($checksum !== '' && !hash_equals(hash('sha256', $json), $checksum)) {
            throw new \moodle_exception('error_checksum', 'local_icpro');
        }
        $data = json_decode($json, false, 128);
        if (!is_object($data) && !is_array($data)) {
            throw new \invalid_parameter_exception('json');
        }
        return $data;
    }
}
