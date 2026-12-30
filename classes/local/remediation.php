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
 * Remedial material: a text or an H5P that a learner sees after a wrong answer.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remediation {
    /** @var string Table with the material. */
    private const TABLE = 'local_icpro_remedy';

    /** @var string[] Content types that show something and ask nothing. */
    private const STATIC = ['H5P.AdvancedText', 'H5P.Text', 'H5P.Image', 'H5P.Link', 'H5P.Table', 'H5P.Audio', 'H5P.Nil',
        'H5P.ContinuousText'];

    /** @var int Most entries of one activity. */
    public const LIMIT = 100;

    /**
     * Material of an activity.
     *
     * @param int $cmid
     * @return \stdClass[]
     */
    public static function all(int $cmid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['cmid' => $cmid], 'id', '*', 0, self::LIMIT));
    }

    /**
     * Material as the player needs it.
     *
     * @param \cm_info $cm
     * @return array[]
     */
    public static function for_player(\cm_info $cm): array {
        return array_map(function (\stdClass $row) use ($cm): array {
            $file = $row->contentid ? pool::file((int) $row->contentid) : null;
            return [
                'id' => (int) $row->id,
                'subcontent' => (string) $row->subcontent,
                'title' => format_string($row->title, true, ['context' => $cm->context, 'escape' => false]),
                'minscaled' => (float) $row->minscaled,
                'html' => format_text((string) $row->content, (int) $row->contentformat, ['context' => $cm->context]),
                'player' => $file ? \core_h5p\player::display(\moodle_url::make_pluginfile_url(
                    $file->get_contextid(),
                    $file->get_component(),
                    $file->get_filearea(),
                    $file->get_itemid(),
                    $file->get_filepath(),
                    $file->get_filename()
                )->out(false), (object) [], true) : '',
            ];
        }, self::all($cm->id));
    }

    /**
     * Store an entry.
     *
     * @param \cm_info $cm
     * @param \stdClass $data With id, subcontent, title, content, contentformat, contentid and minpercent.
     */
    public static function save(\cm_info $cm, \stdClass $data): void {
        global $DB;
        $parts = self::parts($cm->id);
        $subcontent = isset($parts[$data->subcontent]) ? $data->subcontent : '';
        $contentid = (int) $data->contentid;
        $old = $data->id ? $DB->get_record(self::TABLE, ['id' => $data->id, 'cmid' => $cm->id], '*', MUST_EXIST) : null;
        if (
            $contentid && $contentid !== (int) ($old->contentid ?? 0)
                && !isset(pool::available_items($cm->context, $cm->id)[$contentid])
        ) {
            throw new \moodle_exception('error_item', 'local_icpro');
        }
        $row = (object) [
            'cmid' => $cm->id,
            'subcontent' => $subcontent === '' ? null : $subcontent,
            'title' => \core_text::substr($data->title, 0, 255),
            'content' => $data->content,
            'contentformat' => $data->contentformat,
            'contentid' => $contentid,
            'minscaled' => min(100, max(1, (int) $data->minpercent)) / 100,
            'timemodified' => time(),
        ];
        if ($old) {
            $row->id = $old->id;
            $DB->update_record(self::TABLE, $row);
        } else if ($DB->count_records(self::TABLE, ['cmid' => $cm->id]) < self::LIMIT) {
            $DB->insert_record(self::TABLE, $row);
        }
    }

    /**
     * Delete an entry.
     *
     * @param int $cmid
     * @param int $id
     */
    public static function delete(int $cmid, int $id): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id, 'cmid' => $cmid]);
    }

    /**
     * Parts of an activity that have an id of their own, for menus.
     *
     * @param int $cmid
     * @param bool $types Whether the names end with the content type.
     * @return string[] Names by id; the empty id stands for the whole activity.
     */
    public static function parts(int $cmid, bool $types = true): array {
        $menu = ['' => get_string('wholeactivity', 'local_icpro')];
        $file = package::of_activity($cmid);
        if (!$file) {
            return $menu;
        }
        try {
            $content = package::read($file);
        } catch (\moodle_exception $e) {
            return $menu;
        }
        foreach (\local_icpro\shield\content_tree::nodes($content->params, $content->library) as $node) {
            if ($node->id === '' || in_array($node->library, self::STATIC, true)) {
                continue;
            }
            $question = \local_icpro\shield\type\question::create($node->library, $node->params);
            $text = $question ? $question->prompt() : \local_icpro\shield\type\question::text($node->title);
            $menu[$node->id] = shorten_text($text, 70) . ($types ? ' (' . str_replace('H5P.', '', $node->library) . ')' : '');
        }
        return $menu;
    }
}
