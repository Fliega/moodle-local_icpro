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

namespace local_icpro\output;

use local_icpro\shield\json_sanitizer;

/**
 * Changes the parameters of an H5P on their way into the player page.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5p_renderer extends \core_h5p\output\renderer {
    /** @var \stdClass|null Settings of the activity. */
    private static ?\stdClass $config = null;

    /** @var int Seed of the item that is shown next. */
    private static int $seed = 0;

    /** @var bool Whether the parameters of this item were changed. */
    private static bool $done = false;

    /**
     * Constructor.
     *
     * @param \moodle_page $page
     * @param string $target
     * @param \renderer_base $themed Renderer of the theme, which may have changes of its own.
     */
    public function __construct(
        \moodle_page $page,
        $target,
        /** @var \renderer_base Renderer of the theme. */
        private \renderer_base $themed
    ) {
        parent::__construct($page, $target);
    }

    /**
     * Announce the next item.
     *
     * @param \stdClass $config
     * @param int $seed
     */
    public static function expect(\stdClass $config, int $seed): void {
        self::$config = $config;
        self::$seed = $seed;
        self::$done = false;
    }

    /**
     * Whether the item went through this class. If not, the page must not be sent.
     *
     * @return bool
     */
    public static function is_done(): bool {
        return self::$done;
    }

    #[\Override]
    public function h5p_alter_filtered_parameters(&$parameters, string $name, int $majorversion, int $minorversion) {
        $this->themed->h5p_alter_filtered_parameters($parameters, $name, $majorversion, $minorversion);
        if (self::$config && is_object($parameters)) {
            json_sanitizer::for_browser($parameters, $name, self::$config, self::$seed);
            self::$done = true;
        }
    }

    #[\Override]
    public function h5p_alter_styles(&$styles, array $libraries, string $embedtype) {
        global $CFG;
        $this->themed->h5p_alter_styles($styles, $libraries, $embedtype);
        $version = '?ver=' . get_config('local_icpro', 'version');
        $styles[] = (object) ['path' => $CFG->wwwroot . '/local/icpro/assets/h5p.css', 'version' => $version];
        if (self::$config->shield ?? 0) {
            $styles[] = (object) ['path' => $CFG->wwwroot . '/local/icpro/assets/shield.css', 'version' => $version];
        }
        if ((self::$config->brand ?? 0) || get_config('local_icpro', 'brandall')) {
            $styles[] = (object) ['path' => $CFG->wwwroot . '/local/icpro/brand.php',
                'version' => '?rev=' . (int) get_config('local_icpro', 'brandrevision')];
        }
    }

    #[\Override]
    public function h5p_alter_scripts(&$scripts, array $libraries, string $embedtype) {
        global $CFG;
        $this->themed->h5p_alter_scripts($scripts, $libraries, $embedtype);
        $scripts[] = (object) ['path' => $CFG->wwwroot . '/local/icpro/assets/bridge.js',
            'version' => '?ver=' . get_config('local_icpro', 'version')];
    }
}
