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
 * Renderer factory of the player page: gives an own renderer for H5P and leaves all others to the theme.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class player_renderer_factory implements \core\output\renderer_factory\renderer_factory_interface {
    /** @var string Class of the factory that the theme uses. */
    private static string $original = '';

    /** @var \core\output\renderer_factory\renderer_factory_interface Factory of the theme. */
    private \core\output\renderer_factory\renderer_factory_interface $factory;

    /**
     * Constructor, called by the theme.
     *
     * @param \core\output\theme_config $theme
     */
    public function __construct(\core\output\theme_config $theme) {
        $this->factory = new self::$original($theme);
    }

    /**
     * Use this factory for the rest of the request. Has to be called before anything is rendered.
     *
     * @param \moodle_page $page
     */
    public static function install(\moodle_page $page): void {
        // The login of the page may have used the theme already, which then keeps its factory. A fresh copy asks again.
        $page->reload_theme();
        self::$original = $page->theme->rendererfactory;
        $page->theme->rendererfactory = self::class;
    }

    #[\Override]
    public function get_renderer(\moodle_page $page, $component, $subtype = null, $target = null) {
        $renderer = $this->factory->get_renderer($page, $component, $subtype, $target);
        if ($component === 'core_h5p' && !$subtype) {
            return new \local_icpro\output\h5p_renderer($page, $target ?? RENDERER_TARGET_GENERAL, $renderer);
        }
        return $renderer;
    }
}
