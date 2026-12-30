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

namespace local_icpro\studio;

use local_icpro\local\config;
use local_icpro\local\package;
use local_icpro\local\pool;
use local_icpro\shield\server_grader;

/**
 * Activities that follow a master item of the content bank.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class blueprints {
    /** @var string Table of the links. */
    private const TABLE = 'local_icpro_blueprint';

    /** @var int Up to date. */
    public const DONE = 0;
    /** @var int The master has changed. */
    public const WAITING = 1;

    /**
     * Link an activity to a master and take over its package.
     *
     * @param int $contentid
     * @param int $cmid
     * @param bool $autosync Whether later changes follow by themselves.
     * @param bool $regrade Whether attempts are marked again after a change.
     */
    public static function link(int $contentid, int $cmid, bool $autosync, bool $regrade): void {
        global $DB, $USER;
        $DB->delete_records(self::TABLE, ['cmid' => $cmid]);
        $DB->insert_record(self::TABLE, (object) ['contentid' => $contentid, 'cmid' => $cmid, 'autosync' => (int) $autosync,
            'regrade' => (int) $regrade, 'status' => self::WAITING, 'usermodified' => $USER->id, 'timecreated' => time()]);
        self::queue($contentid, $cmid);
    }

    /**
     * Remove a link. The activity keeps its package.
     *
     * @param int $cmid
     */
    public static function unlink(int $cmid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['cmid' => $cmid]);
    }

    /**
     * Queue the work.
     *
     * @param int $contentid
     * @param int $cmid One activity, which the current person wants to change, or 0 for all.
     */
    public static function queue(int $contentid, int $cmid = 0): void {
        global $USER;
        $task = new \local_icpro\task\sync_blueprint();
        $task->set_custom_data(['contentid' => $contentid, 'cmid' => $cmid, 'userid' => $cmid ? (int) $USER->id : 0]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * A master was changed.
     *
     * @param int $contentid
     */
    public static function content_changed(int $contentid): void {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['contentid' => $contentid])) {
            return;
        }
        $DB->set_field(self::TABLE, 'status', self::WAITING, ['contentid' => $contentid]);
        if ($DB->record_exists(self::TABLE, ['contentid' => $contentid, 'autosync' => 1])) {
            self::queue($contentid);
        }
    }

    /**
     * Bring activities up to date.
     *
     * @param int $contentid
     * @param int $cmid One activity, also when it does not follow by itself, or 0 for all that do.
     * @param int $userid Who asked for it. Without a person, those count who made the links.
     * @return int Number of changed activities.
     */
    public static function sync(int $contentid, int $cmid = 0, int $userid = 0): int {
        global $DB;
        $file = pool::file($contentid);
        if (!$file) {
            return 0;
        }
        $changed = 0;
        $filter = ['contentid' => $contentid] + ($cmid ? ['cmid' => $cmid] : ['autosync' => 1]);
        foreach ($DB->get_records(self::TABLE, $filter, 'id') as $link) {
            $old = $DB->record_exists('course_modules', ['id' => $link->cmid, 'deletioninprogress' => 0])
                ? package::of_activity((int) $link->cmid) : null;
            if (!$old) {
                continue;
            }
            if (!self::may_change((int) $link->cmid, $userid ?: (int) $link->usermodified)) {
                // The person has left the course: somebody else has to decide about the next change.
                $DB->set_field(self::TABLE, 'autosync', 0, ['id' => $link->id]);
                continue;
            }
            if ($old->get_contenthash() !== $file->get_contenthash()) {
                package_store::replace_in_activity((int) $link->cmid, $file);
                if ($link->regrade) {
                    self::regrade((int) $link->cmid);
                }
                $changed++;
            }
            $DB->update_record(self::TABLE, (object) ['id' => $link->id, 'status' => self::DONE,
                'contenthash' => $file->get_contenthash(), 'timesynced' => time()]);
        }
        return $changed;
    }

    /**
     * Mark the attempts of an activity again with its current package.
     *
     * An attempt is changed only when it gets better, so nobody loses points because of a mistake of the author.
     *
     * @param int $cmid
     * @return int Number of changed attempts.
     */
    public static function regrade(int $cmid): int {
        global $DB;
        $file = package::of_activity($cmid);
        $cm = get_coursemodule_from_id('h5pactivity', $cmid, 0, false, MUST_EXIST);
        $config = config::get($cmid);
        $content = $file ? package::read($file) : null;
        if (
            !$content || $config->poolmode
                || \local_icpro\shield\json_sanitizer::unsupported($content->params, $content->library)
        ) {
            return 0;
        }
        $changed = 0;
        $users = [];
        $attempts = $DB->get_recordset('h5pactivity_attempts', ['h5pactivityid' => $cm->instance], 'id');
        foreach ($attempts as $attempt) {
            $result = self::mark_again($config, $content, $attempt);
            if ($result) {
                // Grades that a teacher gave for open answers stay part of the result.
                $result['items'] = \local_icpro\gradebook\rubric_grader::with_grades($config, (int) $attempt->id, $result['items']);
                $result['raw'] = (int) array_sum(array_column($result['items'], 'raw'));
                $result['max'] = (int) array_sum(array_column($result['items'], 'max'));
            }
            if ($result && $result['max'] && $result['raw'] / $result['max'] > (float) $attempt->scaled + 0.00001) {
                $DB->update_record('h5pactivity_attempts', (object) ['id' => $attempt->id, 'rawscore' => $result['raw'],
                    'maxscore' => $result['max'], 'scaled' => $result['raw'] / $result['max'], 'timemodified' => time()]);
                self::keep_marks((int) $attempt->id, $result['items']);
                $users[$attempt->userid] = true;
                $changed++;
            }
        }
        $attempts->close();
        $grader = \mod_h5pactivity\local\manager::create_from_coursemodule($cm)->get_grader();
        foreach (array_keys($users) as $userid) {
            $grader->update_grades($userid);
        }
        return $changed;
    }

    /**
     * Store the new marks of the questions, so that a grade given later starts from them.
     *
     * @param int $attemptid
     * @param \stdClass[] $items
     */
    private static function keep_marks(int $attemptid, array $items): void {
        global $DB;
        $marks = array_column($items, null, 'id');
        foreach ($DB->get_records('local_icpro_session', ['attemptid' => $attemptid], '', 'id, result') as $session) {
            $old = json_decode((string) $session->result) ?: [];
            foreach ($old as $item) {
                if (isset($marks[$item->id])) {
                    [$item->raw, $item->max] = [$marks[$item->id]->raw, $marks[$item->id]->max];
                }
            }
            $DB->set_field('local_icpro_session', 'result', json_encode($old), ['id' => $session->id]);
        }
        foreach ($marks as $id => $item) {
            $key = ['attemptid' => $attemptid, 'subcontent' => $id];
            foreach (['rawscore' => $item->raw, 'maxscore' => $item->max] as $field => $value) {
                $DB->set_field('h5pactivity_attempts_results', $field, (int) $value, $key);
            }
        }
    }

    /**
     * Mark one attempt.
     *
     * @param \stdClass $config
     * @param \stdClass $content
     * @param \stdClass $attempt
     * @return array|null
     */
    private static function mark_again(\stdClass $config, \stdClass $content, \stdClass $attempt): ?array {
        global $DB;
        $params = json_decode(json_encode($content->params));
        $session = $DB->get_records(
            'local_icpro_session',
            ['cmid' => $config->cmid, 'attemptid' => $attempt->id],
            'id DESC',
            'id, seed, result',
            0,
            1
        );
        $answers = [];
        if ($session) {
            $session = reset($session);
            foreach (json_decode((string) $session->result) ?: [] as $item) {
                $answers[$item->id] = $item->response;
            }
            \local_icpro\shield\json_sanitizer::personalise($params, $content->library, $config, (int) $session->seed);
        } else {
            if ($config->formulas) {
                return null;
            }
            foreach ($DB->get_records('h5pactivity_attempts_results', ['attemptid' => $attempt->id], 'id') as $row) {
                $answers[(string) $row->subcontent] = implode('[,]', (array) json_decode((string) $row->response));
            }
        }
        if (!$answers) {
            return null;
        }
        $statements = [];
        foreach ($answers as $id => $response) {
            $statements[] = (object) ['object' => (object) ['id' => $id === '' ? '' : '?subContentId=' . $id],
                'result' => (object) ['response' => $response]];
        }
        return server_grader::grade($params, $content->library, $statements);
    }

    /**
     * Links whose activities the current person may change.
     *
     * @param int[] $contextids Contexts of the content banks on the page.
     * @return \stdClass[]
     */
    public static function links(array $contextids): array {
        global $DB;
        if (!$contextids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("SELECT b.*, c.name AS mastername, c.timemodified AS mastertime, a.name AS activityname,
                   co.fullname AS coursename, cm.course
              FROM {local_icpro_blueprint} b
              JOIN {contentbank_content} c ON c.id = b.contentid
              JOIN {course_modules} cm ON cm.id = b.cmid
              JOIN {h5pactivity} a ON a.id = cm.instance
              JOIN {course} co ON co.id = cm.course
             WHERE c.contextid $insql
          ORDER BY c.name, co.fullname, a.name", $params, 0, 1000);
        return array_filter($rows, fn($row) => self::may_change((int) $row->cmid));
    }

    /**
     * Whether a person may exchange the package of an activity.
     *
     * @param int $cmid
     * @param int|null $userid The current person when empty.
     * @return bool
     */
    public static function may_change(int $cmid, ?int $userid = null): bool {
        $context = \context_module::instance($cmid, IGNORE_MISSING);
        return $context && has_capability('moodle/course:manageactivities', $context, $userid)
            && has_capability('local/icpro:manageblueprints', $context->get_course_context(), $userid);
    }
}
