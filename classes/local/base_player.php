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

use local_icpro\output\h5p_renderer;

/**
 * What the players for activities and for embedded H5P have in common.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_player {
    /** @var bool Whether the current page is a player, so that its head needs the script below. */
    private static bool $active = false;

    /**
     * Constructor.
     *
     * @param \cm_info $cm
     */
    public function __construct(
        /** @var \cm_info Activity on the page. */
        protected \cm_info $cm
    ) {
    }

    /**
     * Content of the page.
     *
     * @param \renderer_base $output
     * @return string
     */
    abstract public function render(\renderer_base $output): string;

    /**
     * Script for the head of the page.
     *
     * Core sets the variable H5PIntegration once for each H5P, and the last one would win. The setter joins them, so that
     * several H5P can live on one page. The start waits until the player has restored the saved state.
     *
     * @return string
     */
    public static function head_script(): string {
        if (!self::$active) {
            return '';
        }
        return \html_writer::script('window.H5P = window.H5P || {}; window.H5P.preventInit = true;
            (function() {
                var all;
                Object.defineProperty(window, "H5PIntegration", {
                    get: function() { return all; },
                    set: function(one) {
                        if (!all || !one) { all = one || all; return; }
                        Object.assign(all.contents, one.contents);
                        Object.assign(all.moodleLibraryPaths, one.moodleLibraryPaths);
                        ["loadedJs", "loadedCss"].forEach(function(name) {
                            all[name] = (all[name] || []).concat(one[name] || []);
                        });
                    }
                });
            })();');
    }

    /**
     * Load one H5P.
     *
     * @param \moodle_url $url Address of the package.
     * @param \stdClass $display Display options.
     * @param \stdClass $config Settings of the activity.
     * @param int $seed
     * @return \stdClass With html, title and cid.
     */
    protected function load(\moodle_url $url, \stdClass $display, \stdClass $config, int $seed): \stdClass {
        self::$active = true;
        h5p_renderer::expect($config, $seed);
        $player = new \core_h5p\player($url->out(false), $display, true, '', true);
        $messages = $player->get_messages();
        if (!empty($messages->error) || !empty($messages->exception)) {
            $first = !empty($messages->error) ? reset($messages->error) : null;
            throw new \moodle_exception('error_h5p', 'local_icpro', '', $first->message ?? '');
        }
        $player->add_assets_to_page();
        if (!h5p_renderer::is_done()) {
            // The content did not pass through the plugin, so it may hold answers. Better no page than such a page.
            throw new \moodle_exception('error_protected', 'local_icpro');
        }
        $html = $player->output();
        preg_match('/data-content-id="(\d+)"/', $html, $matches);
        return (object) ['html' => $html, 'title' => $player->get_title(), 'cid' => (int) ($matches[1] ?? 0)];
    }

    /**
     * Address of a stored package.
     *
     * @param \stored_file $file
     * @return \moodle_url
     */
    protected static function url_of(\stored_file $file): \moodle_url {
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
    }

    /**
     * The template with its settings and script.
     *
     * @param \renderer_base $output
     * @param array $data For the template.
     * @param array $settings For the script.
     * @return string
     */
    protected function page(\renderer_base $output, array $data, array $settings): string {
        global $PAGE, $USER;
        $settings += ['cmid' => (int) $this->cm->id, 'userid' => (int) $USER->id];
        $data['json'] = json_encode($settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $PAGE->requires->js_call_amd('local_icpro/player', 'init');
        return $output->render_from_template('local_icpro/player', $data);
    }

    /**
     * Page with nothing but a message.
     *
     * @param \renderer_base $output
     * @param string $key Text with a heading in "<key>_title".
     * @param array $settings Set when the script has something to do.
     * @return string
     */
    protected function message(\renderer_base $output, string $key, array $settings = []): string {
        global $PAGE;
        if ($settings) {
            $PAGE->requires->js_call_amd('local_icpro/lockdown', 'checkBrowser', [$settings]);
        }
        return self::notice($output, get_string($key . '_title', 'local_icpro'), get_string($key, 'local_icpro'));
    }

    /**
     * A message in place of the H5P. The script gives the frame around it a height, else nobody would see it.
     *
     * @param \renderer_base $output
     * @param string $title
     * @param string $text
     * @return string
     */
    public static function notice(\renderer_base $output, string $title, string $text): string {
        global $PAGE;
        $PAGE->requires->js_call_amd('local_icpro/frame', 'showMessage');
        return $output->render_from_template('local_icpro/player_message', ['title' => $title, 'text' => $text]);
    }
}
