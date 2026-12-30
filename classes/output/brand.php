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

/**
 * Colours and additional styles of the site for H5P.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brand {
    /**
     * Style sheet from the settings.
     *
     * @return string
     */
    public static function css(): string {
        $color = (string) get_config('local_icpro', 'brandcolor');
        $css = '';
        if (preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            $text = self::text_color($color);
            $dark = self::shade($color, 0.85);
            // The variables are for content types with the new design of H5P, the rules for all others.
            $css = ":root {--h5p-theme-main-cta-base: $color; --h5p-theme-main-cta-light: $color; --h5p-theme-main-cta-dark: $dark;"
                . " --h5p-theme-contrast-cta: $text; --h5p-theme-focus: $dark;}\n"
                . ".h5p-joubelui-button, .h5p-question-buttons .h5p-joubelui-button, .questionset .qs-startbutton,"
                . " .h5p-dialogcards .h5p-dialogcards-turn {background: $color; color: $text;}\n"
                . ".h5p-joubelui-button:hover, .h5p-joubelui-button:focus {background: $dark; color: "
                    . self::text_color($dark) . ";}\n";
        }
        return $css . get_config('local_icpro', 'brandcss');
    }

    /**
     * Black or white, whichever is easier to read on a colour.
     *
     * @param string $color
     * @return string
     */
    public static function text_color(string $color): string {
        return self::contrast($color, '#ffffff') >= self::contrast($color, '#000000') ? '#ffffff' : '#000000';
    }

    /**
     * Darker or lighter colour.
     *
     * @param string $color
     * @param float $factor Below 1 for darker.
     * @return string
     */
    public static function shade(string $color, float $factor): string {
        $parts = array_map(fn($part) => (int) max(0, min(255, round(hexdec($part) * $factor))), str_split(ltrim($color, '#'), 2));
        return vsprintf('#%02x%02x%02x', $parts);
    }

    /**
     * Contrast of two colours after WCAG 2.
     *
     * @param string $first
     * @param string $second
     * @return float
     */
    public static function contrast(string $first, string $second): float {
        $a = self::luminance($first);
        $b = self::luminance($second);
        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * Relative luminance of a colour.
     *
     * @param string $color Such as "#1177d1".
     * @return float
     */
    private static function luminance(string $color): float {
        $parts = array_map(function (string $part): float {
            $value = hexdec($part) / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($color, '#'), 2));
        return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
    }
}
