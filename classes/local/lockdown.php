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

/**
 * Check for Safe Exam Browser and list of the events of the exam mode.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lockdown {
    /** @var int[] Events of the integrity log with their weight: 1 for information, 2 for a warning, 3 for serious. */
    public const EVENTS = [
        'started' => 1, 'offline' => 1, 'offlinesync' => 1, 'nofullscreen' => 1, 'contextmenu' => 1, 'print' => 2,
        'copy' => 2, 'blur' => 2, 'tabhidden' => 3, 'fullscreenexit' => 3, 'paste' => 3,
    ];

    /**
     * Whether the current browser may show the activity.
     *
     * @param \stdClass $config
     * @return bool
     */
    public static function is_browser_allowed(\stdClass $config): bool {
        global $SESSION;
        return $config->lockdown !== config::LOCKDOWN_SEB || !empty($SESSION->local_icpro_seb[$config->cmid]);
    }

    /**
     * Stop when the browser may not show the activity.
     *
     * @param \stdClass $config
     */
    public static function require_browser(\stdClass $config): void {
        if (!self::is_browser_allowed($config) && !self::is_exempt($config)) {
            throw new \moodle_exception('error_seb', 'local_icpro');
        }
    }

    /**
     * Whether the current person may look at the activity in any browser, as teachers do.
     *
     * @param \stdClass $config
     * @return bool
     */
    public static function is_exempt(\stdClass $config): bool {
        return guard::may_see_answers(\context_module::instance($config->cmid));
    }

    /**
     * Compare what Safe Exam Browser says about its configuration with the keys of the activity.
     *
     * The browser sends a hash of the address of the page and its key. The answer is kept in the login session, so that it
     * does not count for another browser of the same person.
     *
     * @param \stdClass $config
     * @param string $url Address of the page without the part after "#".
     * @param string $hash
     * @return bool
     */
    public static function verify_key(\stdClass $config, string $url, string $hash): bool {
        global $SESSION;
        $page = (new \moodle_url('/local/icpro/player.php'))->out(false);
        if ($config->lockdown !== config::LOCKDOWN_SEB || !str_starts_with($url, $page . '?')) {
            return false;
        }
        foreach (array_filter(explode("\n", $config->sebkeys)) as $key) {
            if (hash_equals(hash('sha256', $url . $key), \core_text::strtolower($hash))) {
                $SESSION->local_icpro_seb[$config->cmid] = time();
                return true;
            }
        }
        return false;
    }

    /**
     * Check the header that older versions of Safe Exam Browser send with every request.
     *
     * @param \stdClass $config
     * @param \moodle_url $url
     */
    public static function verify_header(\stdClass $config, \moodle_url $url): void {
        $hash = $_SERVER['HTTP_X_SAFEEXAMBROWSER_CONFIGKEYHASH'] ?? '';
        if ($hash !== '' && !self::is_browser_allowed($config)) {
            self::verify_key($config, $url->out(false), clean_param($hash, PARAM_ALPHANUM));
        }
    }
}
