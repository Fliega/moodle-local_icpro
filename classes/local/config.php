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
 * Settings of the plugin for one course module.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var string Table with the settings. */
    public const TABLE = 'local_icpro_config';

    /** @var int No exam mode. */
    public const LOCKDOWN_OFF = 0;
    /** @var int Record leaving the page and pasting, block nothing. */
    public const LOCKDOWN_LOG = 1;
    /** @var int Full screen, no clipboard and no context menu. */
    public const LOCKDOWN_STRICT = 2;
    /** @var int As strict, and only in Safe Exam Browser. */
    public const LOCKDOWN_SEB = 3;

    /** @var int The activity shows its own package. */
    public const POOL_OFF = 0;
    /** @var int Draw from chosen items. */
    public const POOL_CHOSEN = 1;
    /** @var int Draw from all H5P items of one content bank. */
    public const POOL_BANK = 2;

    /** @var int Leave a behaviour as the author has set it. */
    public const KEEP = 0;
    /** @var int Switch a behaviour on. */
    public const FORCE_ON = 1;
    /** @var int Switch a behaviour off. */
    public const FORCE_OFF = 2;

    /** @var string[] Modules whose texts can hold embedded H5P. */
    public const EMBEDDING = ['page', 'book', 'lesson', 'label'];

    /** @var array Values of a course module without settings. */
    private const DEFAULTS = [
        'shield' => 0, 'formulas' => 0, 'reveal' => 0, 'lockdown' => 0, 'sebkeys' => '', 'offline' => 0, 'telemetry' => 0,
        'embedded' => 0, 'embeddedmax' => 100, 'poolmode' => 0, 'poolcontextid' => 0, 'poolcount' => 0, 'maxattempts' => 0,
        'remediate' => 0, 'retrymode' => 0, 'solutionmode' => 0, 'brand' => 0, 'manual' => 0, 'rubric' => '',
    ];

    /**
     * Settings of a course module, with defaults when nothing is stored.
     *
     * @param int $cmid
     * @return \stdClass
     */
    public static function get(int $cmid): \stdClass {
        global $DB;
        $cache = \cache::make('local_icpro', 'config');
        $row = $cache->get($cmid);
        if ($row === false) {
            $row = (array) ($DB->get_record(self::TABLE, ['cmid' => $cmid]) ?: []);
            $cache->set($cmid, $row);
        }
        $config = ['cmid' => $cmid];
        foreach (self::DEFAULTS as $name => $default) {
            $config[$name] = is_int($default) ? (int) ($row[$name] ?? $default) : (string) ($row[$name] ?? $default);
        }
        return (object) $config;
    }

    /**
     * Store settings. Unknown fields are ignored and every value is cleaned, because they may come from a backup file.
     *
     * @param int $cmid
     * @param array $values
     */
    public static function save(int $cmid, array $values): void {
        global $DB, $USER;
        $row = array_merge((array) self::get($cmid), array_intersect_key($values, self::DEFAULTS));
        $row = self::clean($row);
        $row['cmid'] = $cmid;
        $row['usermodified'] = (int) $USER->id;
        $row['timemodified'] = time();
        $id = $DB->get_field(self::TABLE, 'id', ['cmid' => $cmid]);
        if ($id) {
            $row['id'] = $id;
            $DB->update_record(self::TABLE, (object) $row);
        } else {
            $DB->insert_record(self::TABLE, (object) $row);
        }
        \cache::make('local_icpro', 'config')->delete($cmid);
    }

    /**
     * Bring values into their allowed range.
     *
     * @param array $row
     * @return array
     */
    private static function clean(array $row): array {
        foreach (['shield', 'formulas', 'reveal', 'offline', 'telemetry', 'embedded', 'remediate', 'brand', 'manual'] as $flag) {
            $row[$flag] = empty($row[$flag]) ? 0 : 1;
        }
        $row['lockdown'] = min(3, max(0, (int) $row['lockdown']));
        $row['embeddedmax'] = min(10000, max(1, (int) $row['embeddedmax']));
        foreach (['poolmode', 'retrymode', 'solutionmode'] as $name) {
            $row[$name] = min(2, max(0, (int) $row[$name]));
        }
        $row['poolcontextid'] = max(0, (int) $row['poolcontextid']);
        $row['poolcount'] = min(100, max(0, (int) $row['poolcount']));
        $row['maxattempts'] = min(100, max(0, (int) $row['maxattempts']));
        preg_match_all('/\b[0-9a-f]{64}\b/i', (string) $row['sebkeys'], $keys);
        $row['sebkeys'] = strtolower(implode("\n", array_slice(array_unique($keys[0]), 0, 50)));
        $row['rubric'] = \local_icpro\gradebook\rubric::from_json((string) $row['rubric'])->to_json();
        // A remedial hint tells that the answer was wrong, which the shield keeps back.
        if ($row['shield']) {
            $row['remediate'] = 0;
        }
        return $row;
    }

    /**
     * Remove everything stored for a course module.
     *
     * @param int $cmid
     */
    public static function delete(int $cmid): void {
        global $DB;
        $liveids = $DB->get_fieldset_select('local_icpro_live', 'id', 'cmid = ?', [$cmid]);
        foreach ($liveids as $liveid) {
            \local_icpro\live\session_manager::delete((int) $liveid);
        }
        $tables = ['config', 'session', 'telemetry', 'integrity', 'embedded', 'pool', 'remedy', 'progress', 'submission',
            'recall', 'blueprint'];
        foreach ($tables as $table) {
            $DB->delete_records('local_icpro_' . $table, ['cmid' => $cmid]);
        }
        \cache::make('local_icpro', 'config')->delete($cmid);
    }

    /**
     * Whether the plugin is switched on for the site.
     *
     * @return bool
     */
    public static function site_enabled(): bool {
        return (bool) get_config('local_icpro', 'enabled');
    }

    /**
     * Whether an H5P activity has to be shown in the own player.
     *
     * @param \stdClass $config
     * @return bool
     */
    public static function needs_player(\stdClass $config): bool {
        if (!self::site_enabled()) {
            // Protection of an exam must not end because the plugin is switched off while it runs.
            return (bool) $config->shield;
        }
        foreach (
            ['shield', 'formulas', 'lockdown', 'offline', 'telemetry', 'poolmode', 'remediate', 'retrymode', 'solutionmode',
                'brand', 'manual', 'maxattempts'] as $name
        ) {
            if ($config->$name) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether results may only come from the own player, because the server decides about them.
     *
     * @param \stdClass $config
     * @return bool
     */
    public static function controls_results(\stdClass $config): bool {
        return $config->shield || $config->poolmode || $config->formulas || $config->maxattempts || $config->manual
            || $config->lockdown >= self::LOCKDOWN_STRICT;
    }

    /**
     * Whether an attempt is handed in once, with a button of the player. A recording or an essay does not end by itself.
     *
     * @param \stdClass $config
     * @return bool
     */
    public static function single_submission(\stdClass $config): bool {
        return $config->shield || $config->poolmode || $config->manual;
    }
}
