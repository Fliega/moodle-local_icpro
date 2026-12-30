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
 * Items of the content bank from which an activity draws.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pool {
    /** @var string Table with the chosen items. */
    private const TABLE = 'local_icpro_pool';

    /** @var int Items offered in the form. */
    private const LIMIT = 2000;

    /**
     * Contexts whose content bank the current person may use for an activity.
     *
     * @param \context $context Module or course.
     * @return \context[] By context id.
     */
    private static function bank_contexts(\context $context): array {
        $coursecontext = $context->get_course_context(false);
        $list = [];
        foreach ($coursecontext ? $coursecontext->get_parent_contexts(true) : [] as $parent) {
            if (has_capability('moodle/contentbank:access', $parent)) {
                $list[$parent->id] = $parent;
            }
        }
        return $list;
    }

    /**
     * Menu of content banks. One that is in use already stays in the list.
     *
     * @param \context $context
     * @param int $cmid
     * @return string[]
     */
    public static function available_banks(\context $context, int $cmid): array {
        $menu = [];
        foreach (self::bank_contexts($context) as $id => $bank) {
            $menu[$id] = $bank->get_context_name(false);
        }
        $used = $cmid ? config::get($cmid)->poolcontextid : 0;
        if ($used && !isset($menu[$used])) {
            $menu[$used] = get_string('poolbankother', 'local_icpro');
        }
        return $menu;
    }

    /**
     * Whether the current person may choose a content bank for an activity.
     *
     * @param int $contextid
     * @param int $cmid
     * @return bool
     */
    public static function may_use_bank(int $contextid, int $cmid): bool {
        return config::get($cmid)->poolcontextid === $contextid
            || isset(self::bank_contexts(\context_module::instance($cmid))[$contextid]);
    }

    /**
     * Menu of items.
     *
     * @param \context $context
     * @param int $cmid
     * @return string[]
     */
    public static function available_items(\context $context, int $cmid): array {
        $menu = self::items_of(array_keys(self::bank_contexts($context)));
        foreach ($cmid ? self::chosen_ids($cmid) : [] as $id) {
            $menu[$id] ??= get_string('poolitemother', 'local_icpro', $id);
        }
        return array_map(fn($name) => format_string($name, true, ['context' => $context]), $menu);
    }

    /**
     * Names of the H5P items of content banks that the current person may see.
     *
     * @param int[] $contextids
     * @return string[] By item id.
     */
    private static function items_of(array $contextids): array {
        global $DB, $USER;
        if (!$contextids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        $params += ['type' => 'contenttype_h5p', 'public' => \core_contentbank\content::VISIBILITY_PUBLIC, 'me' => $USER->id];
        return $DB->get_records_select_menu('contentbank_content', "contextid $insql AND contenttype = :type
            AND (visibility = :public OR usercreated = :me)", $params, 'name, id', 'id, name', 0, self::LIMIT);
    }

    /**
     * Chosen items of an activity.
     *
     * @param int $cmid
     * @return int[]
     */
    public static function chosen_ids(int $cmid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(self::TABLE, 'contentid', 'cmid = ? ORDER BY contentid', [$cmid]));
    }

    /**
     * Store the choice. New items have to be visible for the current person, old ones may stay.
     *
     * @param int $cmid
     * @param array $ids
     */
    public static function choose(int $cmid, array $ids): void {
        global $DB;
        $old = self::chosen_ids($cmid);
        $allowed = self::items_of(array_keys(self::bank_contexts(\context_module::instance($cmid))));
        $new = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if (isset($allowed[$id]) || in_array($id, $old, true)) {
                $new[] = $id;
            }
        }
        foreach (array_diff($old, $new) as $id) {
            $DB->delete_records(self::TABLE, ['cmid' => $cmid, 'contentid' => $id]);
        }
        foreach (array_diff($new, $old) as $id) {
            $DB->insert_record(self::TABLE, (object) ['cmid' => $cmid, 'contentid' => $id]);
        }
    }

    /**
     * Items the values of the form describe, for the check of the form.
     *
     * @param array $data
     * @return int[]
     */
    public static function ids_from_form(array $data): array {
        if ((int) $data['icpro_poolmode'] === config::POOL_CHOSEN) {
            return array_values(array_filter(array_map('intval', (array) ($data['icpro_poolitems'] ?? []))));
        }
        return self::ids_of_bank((int) ($data['icpro_poolcontextid'] ?? 0));
    }

    /**
     * Public H5P items of one content bank.
     *
     * @param int $contextid
     * @return int[]
     */
    private static function ids_of_bank(int $contextid): array {
        global $DB;
        return array_map('intval', array_keys($DB->get_records('contentbank_content', [
            'contextid' => $contextid,
            'contenttype' => 'contenttype_h5p',
            'visibility' => \core_contentbank\content::VISIBILITY_PUBLIC,
        ], 'id', 'id', 0, self::LIMIT)));
    }

    /**
     * Items an activity can draw from at this moment.
     *
     * @param \stdClass $config
     * @return int[]
     */
    public static function ids(\stdClass $config): array {
        global $DB;
        if ($config->poolmode === config::POOL_BANK) {
            return self::ids_of_bank($config->poolcontextid);
        }
        $sql = "SELECT p.contentid
                  FROM {local_icpro_pool} p
                  JOIN {contentbank_content} c ON c.id = p.contentid
                 WHERE p.cmid = ? AND c.contenttype = ?
              ORDER BY p.contentid";
        return array_map('intval', $DB->get_fieldset_sql($sql, [$config->cmid, 'contenttype_h5p']));
    }

    /**
     * Draw items for one attempt. The same seed gives the same items.
     *
     * @param \stdClass $config
     * @param int $seed
     * @return int[]
     */
    public static function draw(\stdClass $config, int $seed): array {
        $ids = self::ids($config);
        $random = new random($seed);
        return array_slice($random->shuffle($ids), 0, max(1, $config->poolcount));
    }

    /**
     * Package of an item.
     *
     * @param int $contentid
     * @return \stored_file|null
     */
    public static function file(int $contentid): ?\stored_file {
        global $DB;
        $record = $DB->get_record('contentbank_content', ['id' => $contentid, 'contenttype' => 'contenttype_h5p']);
        return $record ? (new \contenttype_h5p\content($record))->get_file() : null;
    }

    /**
     * Whether an item is used by an activity with the answer shield, in its pool or as its master.
     *
     * @param int $contentid
     * @return bool
     */
    public static function is_shielded_item(int $contentid): bool {
        global $DB;
        $sql = "SELECT 1
                  FROM {local_icpro_config} c
             LEFT JOIN {local_icpro_pool} p ON p.cmid = c.cmid AND p.contentid = :contentid
             LEFT JOIN {local_icpro_blueprint} m ON m.cmid = c.cmid AND m.contentid = :masterid
                 WHERE c.shield = 1
                       AND (m.id IS NOT NULL OR (c.poolmode = :chosen AND p.id IS NOT NULL)
                            OR (c.poolmode = :bank AND c.poolcontextid = (
                                SELECT b.contextid FROM {contentbank_content} b WHERE b.id = :sameid)))";
        return $DB->record_exists_sql($sql, ['contentid' => $contentid, 'sameid' => $contentid, 'masterid' => $contentid,
            'chosen' => config::POOL_CHOSEN, 'bank' => config::POOL_BANK]);
    }
}
