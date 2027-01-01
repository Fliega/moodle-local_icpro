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
    /** @var string Marks of a text in several languages, which the filter of Moodle needs. */
    private const MULTILANG = '~<(span|lang)\s[^>]*lang=~i';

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

    /**
     * Name of something that a teacher has typed. As plain(), but names in several languages keep their marks.
     *
     * @param string $value
     * @param int $length Longest length in characters.
     * @return string
     */
    public static function title(string $value, int $length = 255): string {
        if (preg_match(self::MULTILANG, $value)) {
            return \core_text::substr(trim(clean_param($value, PARAM_TEXT)), 0, $length);
        }
        return self::plain($value, $length);
    }

    /**
     * Such a name for the page, as plain text. format_string() alone cuts "p<0.05" off, because it takes the sign for a tag.
     *
     * @param string $title
     * @param \context $context
     * @return string
     */
    public static function show_title(string $title, \context $context): string {
        if (preg_match(self::MULTILANG, $title)) {
            return format_string($title, true, ['context' => $context, 'escape' => false]);
        }
        return html_entity_decode(format_string(s($title), true, ['context' => $context]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
