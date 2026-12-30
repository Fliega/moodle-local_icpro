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
 * Results and watched shares by part of an activity, for the condition "H5P milestone" under Restrict access.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class milestones {
    /** @var string Table of the milestones. */
    private const TABLE = 'local_icpro_progress';

    /**
     * Keep the best result of a learner.
     *
     * @param int $cmid
     * @param int $userid
     * @param string $subcontent Id of the part, or an empty text for the whole activity.
     * @param float|null $scaled Result from 0 to 1.
     * @param float|null $watched Watched share of a video from 0 to 1.
     * @param int $length Length of the video in seconds, 0 when it is not known.
     */
    public static function reached(
        int $cmid,
        int $userid,
        string $subcontent,
        ?float $scaled,
        ?float $watched = null,
        int $length = 0
    ): void {
        global $DB;
        // The name "all" stands for the whole: a column that must not be empty cannot hold an empty text on every database.
        $key = ['cmid' => $cmid, 'userid' => $userid, 'subcontent' => $subcontent === '' ? 'all' : $subcontent];
        $row = $DB->get_record(self::TABLE, $key);
        $best = [
            'scaled' => max((float) ($row->scaled ?? 0), min(1, max(0, $scaled ?? 0))),
            'watched' => max((float) ($row->watched ?? 0), min(1, max(0, $watched ?? 0))),
            'length' => max((int) ($row->length ?? 0), $length),
        ];
        if (!$row) {
            try {
                $DB->insert_record(self::TABLE, (object) ($key + $best + ['timemodified' => time()]));
            } catch (\dml_write_exception $e) {
                // A second request of the same learner was faster; the next event brings the value again.
                debugging('Milestone was stored by another request.', DEBUG_DEVELOPER);
            }
        } else if (
            $best['scaled'] > (float) $row->scaled || $best['watched'] > (float) $row->watched
                || $best['length'] > (int) $row->length
        ) {
            $DB->update_record(self::TABLE, (object) (['id' => $row->id, 'timemodified' => time()] + $best));
        }
    }

    /**
     * Length of a video. The browser of a teacher is believed first, then most of the learners, then the one of this learner.
     *
     * @param int $cmid
     * @param int $userid
     * @param string $subcontent
     * @param int $reported Length the browser tells now.
     * @return int Seconds.
     */
    public static function usual_length(int $cmid, int $userid, string $subcontent, int $reported): int {
        global $DB;
        $rows = $DB->get_records_select_menu(
            self::TABLE,
            'cmid = ? AND subcontent = ? AND length > 0',
            [$cmid, $subcontent === '' ? 'all' : $subcontent],
            'userid',
            'userid, length',
            0,
            500
        );
        // Teachers who try the video out leave its length under the number 0.
        if (!empty($rows[0])) {
            return (int) $rows[0];
        }
        $own = (int) ($rows[$userid] ?? 0);
        unset($rows[$userid]);
        sort($rows);
        // Players round the last second differently.
        return max($reported, $own, count($rows) < 3 ? 0 : (int) floor(0.95 * $rows[intdiv(count($rows), 2)]));
    }

    /**
     * The activity may have a new package, whose video has another length.
     *
     * @param int $cmid
     * @param int $before Forget lengths that were stored before this time.
     */
    public static function forget_lengths(int $cmid, int $before): void {
        global $DB;
        $DB->set_field_select(self::TABLE, 'length', 0, 'cmid = ? AND timemodified <= ?', [$cmid, $before]);
    }

    /**
     * Whether a learner has reached a milestone.
     *
     * @param int $cmid
     * @param int $userid
     * @param string $subcontent
     * @param float $scaled Needed result from 0 to 1.
     * @param float $watched Needed share of the video from 0 to 1.
     * @return bool
     */
    public static function has_reached(int $cmid, int $userid, string $subcontent, float $scaled, float $watched): bool {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['cmid' => $cmid, 'userid' => $userid,
            'subcontent' => $subcontent === '' ? 'all' : $subcontent]);
        return self::suffices($row ?: null, $scaled, $watched);
    }

    /**
     * Whether stored values are good enough.
     *
     * @param \stdClass|null $row
     * @param float $scaled
     * @param float $watched
     * @return bool
     */
    public static function suffices(?\stdClass $row, float $scaled, float $watched): bool {
        // The limit allows for rounding: 85 of 100 seconds is enough for 85 percent.
        return $row && (float) $row->scaled + 0.0001 >= $scaled && (float) $row->watched + 0.0001 >= $watched;
    }

    /**
     * All milestones of a learner in a course.
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass[][] Rows by activity and part; an empty part stands for the whole activity.
     */
    public static function of_course(int $courseid, int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql('SELECT p.id, p.cmid, p.subcontent, p.scaled, p.watched
                                        FROM {' . self::TABLE . '} p
                                        JOIN {course_modules} cm ON cm.id = p.cmid
                                       WHERE cm.course = ? AND p.userid = ?', [$courseid, $userid]);
        $list = [];
        foreach ($rows as $row) {
            $list[$row->cmid][$row->subcontent === 'all' ? '' : $row->subcontent] = $row;
        }
        return $list;
    }

    /**
     * Let the course page work out again what the learner may open.
     *
     * @param \cm_info $cm
     * @param int $userid
     */
    public static function notify(\cm_info $cm, int $userid): void {
        global $USER;
        if ((int) $USER->id === $userid) {
            get_fast_modinfo($cm->course, $userid, true);
        }
    }
}
