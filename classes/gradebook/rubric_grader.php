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
 * Manual grades for essays, recordings and documentation tools.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rubric_grader {
    /** @var string Table of the answers. */
    private const TABLE = 'local_icpro_submission';

    /** @var int Points of an open question without points of its own and without a rubric. */
    private const POINTS = 10;

    /** @var int Answers on one page. */
    public const PERPAGE = 100;

    /** @var string File area of recordings. */
    public const FILEAREA = 'recording';

    /**
     * Put open answers into the queue.
     *
     * @param int $cmid
     * @param int $userid
     * @param int $sessionid
     * @param int $attemptid
     * @param \stdClass[] $items With id, library, prompt and response.
     */
    public static function queue(int $cmid, int $userid, int $sessionid, int $attemptid, array $items): void {
        global $DB;
        foreach ($items as $item) {
            $key = ['cmid' => $cmid, 'userid' => $userid, 'sessionid' => $sessionid,
                'subcontent' => $item->id === '' ? 'all' : $item->id];
            $values = ['attemptid' => $attemptid, 'library' => $item->library, 'prompt' => $item->prompt,
                'response' => $item->response, 'timecreated' => time()];
            // A recording has come before the rest and made a row already.
            $old = $DB->get_records(self::TABLE, $key + ['attemptid' => 0], 'id DESC', 'id', 0, 1);
            if ($old) {
                $DB->update_record(self::TABLE, (object) (['id' => reset($old)->id] + $values));
            } else {
                $DB->insert_record(self::TABLE, (object) ($key + $values));
            }
        }
    }

    /**
     * Row for a recording that belongs to a session.
     *
     * @param \stdClass $session
     * @param string $subcontent
     * @return int Id of the row.
     */
    public static function row_for_recording(\stdClass $session, string $subcontent): int {
        global $DB;
        $key = ['cmid' => $session->cmid, 'userid' => $session->userid, 'sessionid' => $session->id,
            'subcontent' => $subcontent === '' ? 'all' : $subcontent, 'attemptid' => 0];
        $id = $DB->get_field(self::TABLE, 'id', $key);
        return (int) ($id ?: $DB->insert_record(self::TABLE, (object) ($key + [
            'library' => 'H5P.AudioRecorder',
            'timecreated' => time(),
        ])));
    }

    /**
     * Answers of an activity that the current person may grade.
     *
     * @param \cm_info $cm
     * @param bool $graded Those with a grade instead of the waiting ones.
     * @param int $page
     * @param int $id Only this one.
     * @return \stdClass[] By id.
     */
    public static function answers(\cm_info $cm, bool $graded, int $page = 0, int $id = 0): array {
        global $DB;
        [$groupsql, $params] = \local_icpro\local\groups::sql($cm, 's.userid');
        $names = \core_user\fields::for_name()->get_sql('u', true)->selects;
        $state = $graded ? '> 0' : '= 0';
        $one = $id ? 'AND s.id = :id' : '';
        $sql = "SELECT s.* $names
                  FROM {local_icpro_submission} s
                  JOIN {user} u ON u.id = s.userid AND u.deleted = 0
                 WHERE s.cmid = :cmid AND s.attemptid > 0 AND s.timegraded $state AND $groupsql $one
              ORDER BY s.timecreated, s.id";
        $params += ['cmid' => $cm->id] + ($id ? ['id' => $id] : []);
        return $DB->get_records_sql($sql, $params, $page * self::PERPAGE, self::PERPAGE);
    }

    /**
     * Number of answers the current person may grade.
     *
     * @param \cm_info $cm
     * @param bool $graded
     * @return int
     */
    public static function count_answers(\cm_info $cm, bool $graded): int {
        global $DB;
        [$groupsql, $params] = \local_icpro\local\groups::sql($cm, 's.userid');
        $state = $graded ? '> 0' : '= 0';
        $sql = "SELECT COUNT(s.id)
                  FROM {local_icpro_submission} s
                  JOIN {user} u ON u.id = s.userid AND u.deleted = 0
                 WHERE s.cmid = :cmid AND s.attemptid > 0 AND s.timegraded $state AND $groupsql";
        return $DB->count_records_sql($sql, $params + ['cmid' => $cm->id]);
    }

    /**
     * Save a grade and work out the attempt again.
     *
     * @param \cm_info $cm
     * @param int $id
     * @param int[] $levels Chosen level by criterion, when the activity has a rubric.
     * @param int|null $percent Grade without a rubric.
     * @param string $feedback
     */
    public static function grade(\cm_info $cm, int $id, array $levels, ?int $percent, string $feedback): void {
        global $DB, $USER;
        // Without a number the lists would not be limited to one answer.
        $id = max(1, $id);
        $answers = self::answers($cm, true, 0, $id) + self::answers($cm, false, 0, $id);
        if (!isset($answers[$id])) {
            throw new \moodle_exception('error_answer', 'local_icpro');
        }
        $rubric = rubric::from_json(config::get($cm->id)->rubric);
        $scaled = $rubric->criteria() ? $rubric->scaled($levels) : ($percent === null ? null : min(100, max(0, $percent)) / 100);
        if ($scaled === null) {
            throw new \moodle_exception('error_rubric', 'local_icpro');
        }
        $DB->update_record(self::TABLE, (object) [
            'id' => $id,
            'graderid' => $USER->id,
            'rubricdata' => json_encode($rubric->criteria() ? array_map('intval', $levels) : []),
            'feedback' => \core_text::substr($feedback, 0, 10000),
            'scaled' => $scaled,
            'timegraded' => time(),
        ]);
        self::update_attempt($cm, $answers[$id]);
        self::publish_feedback($cm, (int) $answers[$id]->userid, (int) $answers[$id]->attemptid);
        \local_icpro\event\answer_graded::create([
            'context' => $cm->context,
            'objectid' => $id,
            'relateduserid' => $answers[$id]->userid,
        ])->trigger();
    }

    /**
     * Put the feedback for an attempt into the gradebook, where the learner reads it as soon as the grade is not hidden.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param int $attemptid
     */
    private static function publish_feedback(\cm_info $cm, int $userid, int $attemptid): void {
        global $DB;
        $where = 'attemptid = ? AND timegraded > 0';
        $texts = $DB->get_records_select_menu(self::TABLE, $where, [$attemptid], 'id', 'id, feedback');
        $texts = array_filter(array_map(fn($text) => trim((string) $text), $texts), fn($text) => $text !== '');
        $grader = \mod_h5pactivity\local\manager::create_from_coursemodule($cm)->get_grader();
        $grader->grade_item_update([$userid => [
            'userid' => $userid,
            'feedback' => implode("\n\n", $texts),
            'feedbackformat' => FORMAT_PLAIN,
            'datesubmitted' => $DB->get_field('h5pactivity_attempts', 'timemodified', ['id' => $attemptid]) ?: null,
        ]]);
    }

    /**
     * Marks of an attempt by question.
     *
     * @param int $sessionid
     * @param int $attemptid
     * @return \stdClass[] With id, number, raw and max.
     */
    private static function marks(int $sessionid, int $attemptid): array {
        global $DB;
        $session = $DB->get_record('local_icpro_session', ['id' => $sessionid], 'id, attemptid, result');
        if ($session && (int) $session->attemptid === $attemptid) {
            return json_decode((string) $session->result) ?: [];
        }
        // The learner went on in the same session, which knows the last attempt only.
        $fields = 'id, subcontent, rawscore, maxscore';
        $rows = $DB->get_records('h5pactivity_attempts_results', ['attemptid' => $attemptid], 'id', $fields);
        $parts = array_filter($rows, fn($row) => (string) $row->subcontent !== '');
        return array_values(array_map(fn($row) => (object) ['id' => (string) $row->subcontent, 'number' => 0,
            'raw' => (int) $row->rawscore, 'max' => (int) $row->maxscore], $parts ?: $rows));
    }

    /**
     * Marks with the grades a teacher has given for open answers.
     *
     * @param \stdClass $config
     * @param int $attemptid
     * @param \stdClass[] $items With id, raw and max.
     * @return \stdClass[]
     */
    public static function with_grades(\stdClass $config, int $attemptid, array $items): array {
        global $DB;
        $where = 'attemptid = ? AND timegraded > 0';
        $grades = $DB->get_records_select_menu(self::TABLE, $where, [$attemptid], '', 'subcontent, scaled');
        $weight = rubric::from_json($config->rubric)->max() ?: self::POINTS;
        foreach ($items as $item) {
            $scaled = $grades[$item->id === '' ? 'all' : $item->id] ?? null;
            if ($scaled !== null) {
                $item->max = $item->max ?: $weight;
                $item->raw = round((float) $scaled * $item->max);
            }
        }
        return $items;
    }

    /**
     * Points of an attempt from the marks of the questions and the manual grades.
     *
     * @param \cm_info $cm
     * @param \stdClass $answer
     */
    private static function update_attempt(\cm_info $cm, \stdClass $answer): void {
        global $DB;
        $config = config::get($cm->id);
        $marks = self::marks((int) $answer->sessionid, (int) $answer->attemptid);
        $items = self::with_grades($config, (int) $answer->attemptid, $marks);
        // Points reached and possible for each H5P of the session. From a pool, each of them counts the same, whatever number
        // of points it has, as in submission_service.
        $groups = [];
        foreach ($items as $item) {
            $groups[$item->number][0] = ($groups[$item->number][0] ?? 0) + $item->raw;
            $groups[$item->number][1] = ($groups[$item->number][1] ?? 0) + $item->max;
        }
        if (!$groups) {
            return;
        }
        foreach ($items as $item) {
            // Access can depend on one question, and the points of an essay are known only now.
            if ($item->max && (string) $item->id !== '') {
                \local_icpro\local\milestones::reached(
                    $cm->id,
                    (int) $answer->userid,
                    (string) $item->id,
                    $item->raw / $item->max
                );
            }
        }
        $raw = array_sum(array_column($groups, 0));
        $max = array_sum(array_column($groups, 1));
        if ($config->poolmode) {
            $raw = round(100 * array_sum(array_map(fn($group) => $group[1] ? $group[0] / $group[1] : 0, $groups)) / count($groups));
            $max = 100;
        }
        $DB->update_record('h5pactivity_attempts', (object) [
            'id' => $answer->attemptid,
            'rawscore' => (int) $raw,
            'maxscore' => (int) $max,
            'scaled' => $max ? $raw / $max : 0,
            'timemodified' => time(),
        ]);
        self::update_gradebook($cm, (int) $answer->userid, (int) $answer->attemptid);
        \local_icpro\local\milestones::reached($cm->id, (int) $answer->userid, '', $max ? $raw / $max : 0);
    }

    /**
     * Let an attempt count when all of its open answers are graded, and not earlier: a waiting essay is no zero.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param int $attemptid
     */
    public static function update_gradebook(\cm_info $cm, int $userid, int $attemptid): void {
        global $DB;
        $waits = $DB->record_exists(self::TABLE, ['attemptid' => $attemptid, 'timegraded' => 0]);
        $DB->set_field('h5pactivity_attempts', 'completion', $waits ? 0 : 1, ['id' => $attemptid]);
        $manager = \mod_h5pactivity\local\manager::create_from_coursemodule($cm);
        $grader = $manager->get_grader();
        if ($manager->get_users_scaled_score($userid) || !$manager->is_tracking_enabled()) {
            $grader->update_grades($userid);
        } else {
            $grader->grade_item_update([$userid => ['userid' => $userid, 'rawgrade' => null]]);
        }
    }

    /**
     * Grades and feedback a learner may read.
     *
     * @param int $cmid
     * @param int $userid
     * @return \stdClass[]
     */
    public static function feedback_for(int $cmid, int $userid): array {
        global $DB;
        return $DB->get_records_select(
            self::TABLE,
            'cmid = ? AND userid = ? AND timegraded > 0',
            [$cmid, $userid],
            'timegraded DESC',
            '*',
            0,
            50
        );
    }
}
