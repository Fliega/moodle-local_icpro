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

namespace local_icpro\check;

use core\check\check;
use core\check\result;

/**
 * Tells the administrator when Moodle does not call the plugin, because protected exams would open in the normal player.
 *
 * This can happen when the plugin folder is replaced while the site is in use.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class protection extends check {
    /** @var string[] Hooks that lead an H5P to the own player. */
    private const HOOKS = [\core\hook\after_config::class, \core\hook\output\before_http_headers::class];

    #[\Override]
    public function get_name(): string {
        return get_string('check_protection', 'local_icpro');
    }

    #[\Override]
    public function get_action_link(): ?\action_link {
        return new \action_link(new \moodle_url('/admin/purgecaches.php'), get_string('purgecaches', 'admin'));
    }

    #[\Override]
    public function get_result(): result {
        $working = true;
        foreach (self::HOOKS as $hook) {
            $callbacks = \core\di::get(\core\hook\manager::class)->get_callbacks_for_hook($hook);
            $working = $working && preg_grep('/^\\\\?local_icpro\\\\/', array_column($callbacks, 'callback'));
        }
        return self::judge($working);
    }

    /**
     * Result for the report.
     *
     * @param bool $working
     * @return result
     */
    public static function judge(bool $working): result {
        return new result(
            $working ? result::OK : result::CRITICAL,
            get_string($working ? 'check_protection_ok' : 'check_protection_off', 'local_icpro'),
            get_string('check_protection_help', 'local_icpro')
        );
    }
}
