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

namespace local_icpro\shield;

/**
 * Walks through the parts of an H5P: the content itself and every content inside of it.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_tree {
    /** @var int Nesting that no real content reaches. */
    private const MAXDEPTH = 60;

    /**
     * All contents, the outermost first.
     *
     * Objects in the result are the ones of the parameters, so changing them changes the content.
     *
     * @param mixed $params Parameters of the outermost content.
     * @param string $library Name of its library, such as "H5P.QuestionSet".
     * @return \stdClass[] With library, params, id (sub-content id, empty for the outermost) and parent (index or null).
     */
    public static function nodes($params, string $library): array {
        $nodes = [(object) ['library' => $library, 'params' => $params, 'id' => '', 'parent' => null, 'title' => '']];
        self::collect($params, 0, $nodes, 0);
        return $nodes;
    }

    /**
     * Find contents below a value.
     *
     * @param mixed $value
     * @param int $parent Index of the content that holds the value.
     * @param array $nodes
     * @param int $depth
     */
    private static function collect($value, int $parent, array &$nodes, int $depth): void {
        if ($depth > self::MAXDEPTH) {
            throw new \moodle_exception('error_contentdepth', 'local_icpro');
        }
        if (!is_array($value) && !is_object($value)) {
            return;
        }
        if (is_object($value) && self::is_content($value)) {
            $nodes[] = (object) [
                'library' => explode(' ', $value->library)[0],
                'params' => $value->params,
                'id' => is_string($value->subContentId ?? null) ? $value->subContentId : '',
                'parent' => $parent,
                'title' => is_string($value->metadata->title ?? null) ? $value->metadata->title : '',
            ];
            $parent = count($nodes) - 1;
            $value = $value->params;
        }
        foreach ($value as $child) {
            self::collect($child, $parent, $nodes, $depth + 1);
        }
    }

    /**
     * Whether an object is a content with a library of its own.
     *
     * @param \stdClass $value
     * @return bool
     */
    public static function is_content(\stdClass $value): bool {
        return is_string($value->library ?? null) && isset($value->params) && is_object($value->params)
            && preg_match('/^[A-Za-z0-9.\-_]+ \d+\.\d+$/', $value->library);
    }

    /**
     * Change every text of one content, but not those of contents inside of it.
     *
     * @param \stdClass|array $value
     * @param callable $change Gets the text and gives the new one.
     */
    public static function map_strings(&$value, callable $change): void {
        foreach ($value as $key => &$child) {
            if (is_string($child)) {
                if ($key !== 'library' && $key !== 'subContentId') {
                    $child = $change($child);
                }
            } else if (is_array($child) || (is_object($child) && !self::is_content($child))) {
                self::map_strings($child, $change);
            }
        }
    }
}
