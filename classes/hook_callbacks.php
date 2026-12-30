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

namespace local_icpro;

use local_icpro\local\config;

/**
 * Callbacks for hooks of core.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Look at requests that could lead around the player.
     *
     * @param \core\hook\after_config $hook
     */
    public static function after_config(\core\hook\after_config $hook): void {
        if (during_initial_install() || !get_config('local_icpro', 'version')) {
            return;
        }
        \local_icpro\local\guard::check_request();
    }

    /**
     * Second check for the page of core, and the cards on the Dashboard.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE, $SCRIPT;
        if (
            $SCRIPT === '/h5p/embed.php' && $PAGE->cm && $PAGE->cm->modname === 'h5pactivity'
                && config::needs_player(config::get($PAGE->cm->id))
        ) {
            redirect(new \moodle_url('/local/icpro/player.php', ['id' => $PAGE->cm->id]));
        }
        if ($PAGE->pagetype === 'my-index') {
            \local_icpro\output\recall_card::add($PAGE);
        }
    }

    /**
     * Script that has to run before the ones of H5P.
     *
     * @param \core\hook\output\before_standard_head_html_generation $hook
     */
    public static function before_head(\core\hook\output\before_standard_head_html_generation $hook): void {
        $hook->add_html(\local_icpro\local\base_player::head_script());
    }

    /**
     * Send embedded H5P with a grade to the player.
     *
     * @param \core\hook\output\before_footer_html_generation $hook
     */
    public static function before_footer(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE;
        if (during_initial_install() || !isloggedin() || isguestuser() || !config::site_enabled()) {
            return;
        }
        $cmids = [];
        if ($PAGE->cm) {
            if (in_array($PAGE->cm->modname, config::EMBEDDING, true) && config::get($PAGE->cm->id)->embedded) {
                $cmids[] = (int) $PAGE->cm->id;
            }
        } else if (str_starts_with($PAGE->pagetype, 'course-view') && $PAGE->course->id) {
            // Only labels show their text on the course page.
            foreach (get_fast_modinfo($PAGE->course)->get_instances_of('label') as $cm) {
                if ($cm->uservisible && config::get($cm->id)->embedded) {
                    $cmids[] = (int) $cm->id;
                }
            }
        }
        if ($cmids) {
            $PAGE->requires->js_call_amd('local_icpro/xapi_catcher', 'init', [array_slice($cmids, 0, 100), (bool) $PAGE->cm]);
        }
    }
}
