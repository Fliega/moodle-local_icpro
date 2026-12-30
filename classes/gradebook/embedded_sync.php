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

namespace local_icpro\gradebook;

use local_icpro\local\config;

/**
 * One grade for all H5P in the texts of a page, book, lesson or label.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embedded_sync {
    /** @var string Table with the best results. */
    private const TABLE = 'local_icpro_embedded';

    /** @var int Number of the grade item in a lesson, which has grades of its own under 0. Moodle needs no name from 1000 on. */
    private const LESSONITEM = 1900;

    /** @var array[] Grade to pass and category of lesson items, noted before core saves the form. */
    private static array $remembered = [];

    /** @var array Tables and columns with the texts, and the column that points to the activity. */
    private const TEXTS = [
        'page' => [['page', ['intro', 'content'], 'id']],
        'label' => [['label', ['intro'], 'id']],
        'book' => [['book', ['intro'], 'id'], ['book_chapters', ['content'], 'bookid']],
        'lesson' => [['lesson', ['intro'], 'id'], ['lesson_pages', ['contents'], 'lessonid']],
    ];

    /**
     * Files embedded in the texts of an activity.
     *
     * @param \cm_info $cm
     * @return string[] File names by the path hash of the file.
     */
    public static function items(\cm_info $cm): array {
        $links = [];
        $names = [];
        foreach (self::texts($cm) as $text) {
            // The editor writes the address of the file into a placeholder.
            preg_match_all('~(?:@@PLUGINFILE@@|/(?:token|webservice/)?pluginfile\.php)/[^"\'<>\s]+?\.h5p~i', $text, $matches);
            foreach ($matches[0] as $link) {
                if (str_starts_with($link, '@@')) {
                    $names[rawurldecode(basename(html_entity_decode($link)))] = true;
                } else {
                    $links[] = $link;
                }
            }
        }
        $items = [];
        $areas = ['intro', 'content', 'chapter', 'page_contents'];
        foreach (get_file_storage()->get_area_files($cm->context->id, 'mod_' . $cm->modname, $areas) as $file) {
            if (!$file->is_directory() && isset($names[$file->get_filename()])) {
                $items[$file->get_pathnamehash()] = $file->get_filename();
            }
        }
        foreach ($links as $link) {
            $file = \local_icpro\local\guard::find_package((new \moodle_url(html_entity_decode($link)))->out(false));
            // Protected questions stay in their activity, and private files are not for others.
            if ($file && $file->get_component() !== 'user' && !\local_icpro\local\guard::holds_answers($file)) {
                $items[$file->get_pathnamehash()] = $file->get_filename();
            }
        }
        return $items;
    }

    /**
     * Texts of an activity.
     *
     * @param \cm_info $cm
     * @return string[]
     */
    private static function texts(\cm_info $cm): array {
        global $DB;
        $texts = [];
        foreach (self::TEXTS[$cm->modname] ?? [] as [$table, $columns, $key]) {
            foreach ($DB->get_records($table, [$key => $cm->instance], '', 'id, ' . implode(', ', $columns)) as $row) {
                foreach ($columns as $column) {
                    $texts[] = (string) $row->$column;
                }
            }
        }
        return $texts;
    }

    /**
     * Key of an address, if it is embedded in the activity.
     *
     * @param \cm_info $cm
     * @param string $url
     * @return string|null
     */
    public static function item(\cm_info $cm, string $url): ?string {
        $file = \local_icpro\local\guard::find_package($url, false);
        $key = $file ? $file->get_pathnamehash() : '';
        return isset(self::items($cm)[$key]) ? $key : null;
    }

    /**
     * Store the result of one H5P.
     *
     * @param \cm_info $cm
     * @param string $url
     * @param \stdClass[] $statements The first one speaks about the whole H5P.
     * @return array With stored, done and total.
     */
    public static function store(\cm_info $cm, string $url, array $statements): array {
        global $DB, $USER;
        $config = config::get($cm->id);
        $items = $config->embedded && config::site_enabled() ? self::items($cm) : [];
        $file = $items ? \local_icpro\local\guard::find_package($url, false) : null;
        $key = $file ? $file->get_pathnamehash() : '';
        $score = $statements[0]->result->score ?? null;
        $max = is_numeric($score->max ?? null) ? min(100000, max(0, (float) $score->max)) : 0;
        if (!isset($items[$key]) || !$max || !self::is_learner($cm, $USER->id)) {
            return ['stored' => false, 'done' => 0, 'total' => count($items)];
        }
        $raw = min($max, max(0, (float) ($score->raw ?? 0)));
        $lock = \local_icpro\local\session::lock($cm->id, $USER->id);
        try {
            $id = ['cmid' => $cm->id, 'userid' => $USER->id, 'itemkey' => $key];
            $old = $DB->get_record(self::TABLE, $id);
            $row = (object) ($id + ['rawscore' => $raw, 'maxscore' => $max, 'scaled' => $raw / $max, 'timemodified' => time()]);
            if (!$old) {
                $DB->insert_record(self::TABLE, $row);
            } else if ($row->scaled > (float) $old->scaled) {
                $row->id = $old->id;
                $DB->update_record(self::TABLE, $row);
            }
        } finally {
            $lock->release();
        }
        self::update_grades($cm, $config, [$USER->id]);
        $done = $DB->count_records(self::TABLE, ['cmid' => $cm->id, 'userid' => $USER->id]);
        if (!array_diff_key($items, array_flip(self::keys_of($cm->id, $USER->id)))) {
            self::complete($cm, $USER->id);
        }
        return ['stored' => true, 'done' => $done, 'total' => count($items)];
    }

    /**
     * Whether results of a person count. Teachers who try the page out get no grade.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return bool
     */
    private static function is_learner(\cm_info $cm, int $userid): bool {
        return is_enrolled($cm->context, $userid, '', true)
            && !has_capability('moodle/course:manageactivities', $cm->context, $userid);
    }

    /**
     * Items a learner has finished.
     *
     * @param int $cmid
     * @param int $userid
     * @return string[]
     */
    private static function keys_of(int $cmid, int $userid): array {
        global $DB;
        return $DB->get_fieldset_select(self::TABLE, 'itemkey', 'cmid = ? AND userid = ?', [$cmid, $userid]);
    }

    /**
     * Mark the activity as done when learners do that by hand; the other rules belong to the activity itself.
     *
     * @param \cm_info $cm
     * @param int $userid
     */
    private static function complete(\cm_info $cm, int $userid): void {
        $completion = new \completion_info($cm->get_course());
        if ((int) $completion->is_enabled($cm) === COMPLETION_TRACKING_MANUAL) {
            $completion->update_state($cm, COMPLETION_COMPLETE, $userid);
        }
    }

    /**
     * Note the settings of the own grade item of a lesson. Core gives it those of the lesson when the form is saved.
     *
     * @param int $cmid
     */
    public static function remember_grade_item(int $cmid): void {
        $item = self::lesson_item($cmid);
        if ($item) {
            self::$remembered[$cmid] = [(float) $item->gradepass, (int) $item->categoryid];
        }
    }

    /**
     * Put the noted settings back.
     *
     * @param int $cmid
     */
    public static function restore_grade_item(int $cmid): void {
        $item = isset(self::$remembered[$cmid]) ? self::lesson_item($cmid) : null;
        if ($item) {
            [$pass, $category] = self::$remembered[$cmid];
            if ((float) $item->gradepass !== $pass) {
                $item->gradepass = $pass;
                $item->update('local/icpro');
            }
            if ((int) $item->categoryid !== $category) {
                $item->set_parent($category);
            }
        }
        unset(self::$remembered[$cmid]);
    }

    /**
     * The own grade item of a lesson.
     *
     * @param int $cmid
     * @return \grade_item|null
     */
    private static function lesson_item(int $cmid): ?\grade_item {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        [$course, $cm] = get_course_and_cm_from_cmid($cmid);
        return $cm->modname === 'lesson' ? (\grade_item::fetch(self::item_key($cm, (int) $course->id)) ?: null) : null;
    }

    /**
     * Remove the grades that came from the H5P in a text, after a reset of the course.
     *
     * @param int $cmid
     */
    public static function reset_grades(int $cmid): void {
        global $CFG;
        if (!config::get($cmid)->embedded) {
            return;
        }
        require_once($CFG->libdir . '/gradelib.php');
        [$course, $cm] = get_course_and_cm_from_cmid($cmid);
        $number = self::item_number($cm);
        grade_update('local/icpro', $course->id, 'mod', $cm->modname, $cm->instance, $number, null, ['reset' => true]);
    }

    /**
     * Settings or texts have changed: create, change or remove the grade item and work out the grades again.
     *
     * @param int $cmid
     */
    public static function settings_changed(int $cmid): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        [$course, $cm] = get_course_and_cm_from_cmid($cmid);
        $config = config::get($cmid);
        if (!in_array($cm->modname, config::EMBEDDING, true)) {
            return;
        }
        if (!$config->embedded) {
            if (\grade_item::fetch(self::item_key($cm, (int) $course->id))) {
                $number = self::item_number($cm);
                grade_update('local/icpro', $course->id, 'mod', $cm->modname, $cm->instance, $number, null, ['deleted' => 1]);
            }
            return;
        }
        $users = $DB->get_fieldset_select(self::TABLE, 'DISTINCT userid', 'cmid = ?', [$cmid]);
        self::update_grades($cm, $config, array_map('intval', $users));
    }

    /**
     * Fields that find the grade item.
     *
     * @param \cm_info $cm
     * @param int $courseid
     * @return array
     */
    private static function item_key(\cm_info $cm, int $courseid): array {
        return ['courseid' => $courseid, 'itemtype' => 'mod', 'itemmodule' => $cm->modname, 'iteminstance' => $cm->instance,
            'itemnumber' => self::item_number($cm)];
    }

    /**
     * Number of the grade item.
     *
     * @param \cm_info $cm
     * @return int
     */
    private static function item_number(\cm_info $cm): int {
        return $cm->modname === 'lesson' ? self::LESSONITEM : 0;
    }

    /**
     * Send grades to the gradebook.
     *
     * @param \cm_info $cm
     * @param \stdClass $config
     * @param int[] $userids
     */
    public static function update_grades(\cm_info $cm, \stdClass $config, array $userids): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $items = self::items($cm);
        $grades = [];
        foreach (array_chunk($userids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $rows = $DB->get_recordset_select(self::TABLE, "userid $insql AND cmid = ?", array_merge($params, [$cm->id]), 'userid');
            foreach ($rows as $row) {
                $grades[$row->userid] ??= (object) ['userid' => (int) $row->userid, 'rawgrade' => 0];
                if (isset($items[$row->itemkey])) {
                    $grades[$row->userid]->rawgrade += $config->embeddedmax * (float) $row->scaled / count($items);
                }
            }
            $rows->close();
        }
        $number = self::item_number($cm);
        $details = [
            'itemname' => \core_text::substr($cm->get_name() . ($number ? ' (H5P)' : ''), 0, 255),
            'idnumber' => $number ? '' : $cm->idnumber,
            'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => $config->embeddedmax,
            'grademin' => 0,
        ];
        grade_update('local/icpro', $cm->course, 'mod', $cm->modname, $cm->instance, $number, $grades ?: null, $details);
    }
}
