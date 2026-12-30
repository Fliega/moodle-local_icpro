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
 * Texts that people type into the forms of the plugin.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text {
    /**
     * Plain text of limited length. Removes tags but keeps signs such as "p<0.05", which PARAM_TEXT cuts off.
     *
     * @param string $value
     * @param int $length Longest length in characters.
     * @return string
     */
    public static function plain(string $value, int $length): string {
        $value = fix_utf8($value);
        do {
            $before = $value;
            $value = preg_replace('~<(?=[a-z/!?])[^<>]*>~i', '', $value) ?? '';
        } while ($value !== $before);
        return \core_text::substr(trim($value), 0, $length);
    }
}
