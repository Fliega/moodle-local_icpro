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
 * Work of one learner on one activity: seed, drawn items and saved state.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session {
    /** @var string Table of the sessions. */
    private const TABLE = 'local_icpro_session';

    /** @var int In use. */
    public const OPEN = 0;
    /** @var int Handed in. */
    public const DONE = 1;
    /** @var int Left behind, because the activity was changed. */
    public const REPLACED = 2;

    /** @var int Largest saved state, in bytes. */
    public const MAXSTATE = 1048576;

    /** @var int Ids of submissions that are remembered. */
    private const RECEIPTS = 20;

    /**
     * Current session of a learner. A new one begins when there is none, or when the package has changed since.
     *
     * @param \stdClass $config
     * @param int $userid
     * @return \stdClass Row, with items as a list of objects with id (content bank item or 0) and hash.
     */
    public static function open(\stdClass $config, int $userid): \stdClass {
        global $DB;
        $lock = self::lock($config->cmid, $userid);
        try {
            $rows = $DB->get_records(self::TABLE, ['cmid' => $config->cmid, 'userid' => $userid, 'state' => self::OPEN], 'id DESC');
            $current = null;
            foreach ($rows as $row) {
                $row = self::prepare($row);
                if (!$current && !$row->timesubmitted && self::is_usable($config, $row)) {
                    $current = $row;
                    continue;
                }
                // Where people can hand in again, a session stays open after it was handed in. It ends here, when the page is
                // opened the next time.
                $state = $row->timesubmitted ? self::DONE : self::REPLACED;
                $DB->update_record(self::TABLE, (object) ['id' => $row->id, 'state' => $state, 'clientstate' => null]);
            }
            return $current ?? self::create($config, $userid);
        } finally {
            $lock->release();
        }
    }

    /**
     * Lock for one learner in one activity.
     *
     * @param int $cmid
     * @param int $userid
     * @return \core\lock\lock
     */
    public static function lock(int $cmid, int $userid): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('local_icpro')->get_lock("session/$cmid/$userid", 15);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'local_icpro');
        }
        return $lock;
    }

    /**
     * Row with its lists decoded.
     *
     * @param \stdClass $row
     * @return \stdClass
     */
    private static function prepare(\stdClass $row): \stdClass {
        foreach (['id', 'cmid', 'userid', 'seed', 'state', 'attemptid', 'timecreated', 'timesubmitted'] as $name) {
            $row->$name = (int) $row->$name;
        }
        $row->items = json_decode((string) $row->items) ?: [];
        return $row;
    }

    /**
     * Whether a session still fits the settings and packages of the activity.
     *
     * @param \stdClass $config
     * @param \stdClass $row
     * @return bool
     */
    private static function is_usable(\stdClass $config, \stdClass $row): bool {
        if (!$row->items || (bool) $config->poolmode !== (bool) $row->items[0]->id) {
            return false;
        }
        if ($config->poolmode && count($row->items) !== min($config->poolcount, count(pool::ids($config)))) {
            return false;
        }
        foreach ($row->items as $item) {
            $file = self::file($config->cmid, (int) $item->id);
            if (!$file || $file->get_contenthash() !== $item->hash) {
                return false;
            }
        }
        return true;
    }

    /**
     * Package of an item.
     *
     * @param int $cmid
     * @param int $contentid Content bank item, or 0 for the package of the activity.
     * @return \stored_file|null
     */
    public static function file(int $cmid, int $contentid): ?\stored_file {
        return $contentid ? pool::file($contentid) : package::of_activity($cmid);
    }

    /**
     * Begin a session.
     *
     * @param \stdClass $config
     * @param int $userid
     * @return \stdClass
     */
    private static function create(\stdClass $config, int $userid): \stdClass {
        global $DB;
        $seed = random_int(1, 2147483646);
        $items = [];
        foreach ($config->poolmode ? pool::draw($config, $seed) : [0] as $contentid) {
            $file = self::file($config->cmid, $contentid);
            if ($file) {
                package::snapshot($file);
                $items[] = (object) ['id' => $contentid, 'hash' => $file->get_contenthash()];
            }
        }
        if (!$items) {
            throw new \moodle_exception($config->poolmode ? 'error_poolempty' : 'error_package', 'local_icpro');
        }
        $row = (object) [
            'cmid' => $config->cmid,
            'userid' => $userid,
            'seed' => $seed,
            'token' => random_string(40),
            'items' => json_encode($items),
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $id = $DB->insert_record(self::TABLE, $row);
        return self::prepare($DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Session of the current person by its token.
     *
     * @param int $cmid
     * @param string $token
     * @return \stdClass
     */
    public static function by_token(int $cmid, string $token): \stdClass {
        global $DB, $USER;
        $row = $DB->get_record(self::TABLE, ['cmid' => $cmid, 'userid' => $USER->id, 'token' => $token]);
        if (!$row) {
            throw new \moodle_exception('error_session', 'local_icpro');
        }
        return self::prepare($row);
    }

    /**
     * Session by id, for reports.
     *
     * @param int $cmid
     * @param int $id
     * @return \stdClass
     */
    public static function by_id(int $cmid, int $id): \stdClass {
        global $DB;
        return self::prepare($DB->get_record(self::TABLE, ['cmid' => $cmid, 'id' => $id], '*', MUST_EXIST));
    }

    /**
     * Personal parameters of one item, with the answers.
     *
     * @param \stdClass $config
     * @param \stdClass $row
     * @param int $number
     * @return \stdClass With library and params.
     */
    public static function content(\stdClass $config, \stdClass $row, int $number): \stdClass {
        $content = package::from_snapshot($row->items[$number]->hash);
        if (!$content) {
            throw new \moodle_exception('error_package', 'local_icpro');
        }
        \local_icpro\shield\json_sanitizer::personalise($content->params, $content->library, $config, self::seed($row, $number));
        return $content;
    }

    /**
     * Seed of one item, so that equal questions in a pool get different numbers.
     *
     * @param \stdClass $row
     * @param int $number
     * @return int
     */
    public static function seed(\stdClass $row, int $number): int {
        return $row->seed + $number;
    }

    /**
     * Note that a window shows the attempt now. Older windows may still hand in, but no longer save over the newest one.
     *
     * @param \stdClass $row
     * @return string Name of the window.
     */
    public static function new_page(\stdClass $row): string {
        global $DB;
        $row->pageid = random_string(20);
        $DB->set_field(self::TABLE, 'pageid', $row->pageid, ['id' => $row->id]);
        return $row->pageid;
    }

    /**
     * Keep the state of the player.
     *
     * @param \stdClass $row
     * @param string $state JSON object with the state of each item.
     */
    public static function save_state(\stdClass $row, string $state): void {
        global $DB;
        if (strlen($state) > self::MAXSTATE || !is_object(json_decode($state))) {
            throw new \invalid_parameter_exception('state');
        }
        $DB->update_record(self::TABLE, (object) ['id' => $row->id, 'clientstate' => $state, 'timemodified' => time()]);
    }

    /**
     * Whether a submission has arrived before. The player sends again when it did not get an answer.
     *
     * @param \stdClass $row
     * @param string $submissionid
     * @return \stdClass|null Result of that time.
     */
    public static function receipt(\stdClass $row, string $submissionid): ?\stdClass {
        return json_decode((string) $row->receipts)->$submissionid ?? null;
    }

    /**
     * Note that something was handed in.
     *
     * @param \stdClass $row
     * @param string $submissionid
     * @param \stdClass $answer What the player was told.
     * @param array $result Marks by question.
     * @param int $attemptid
     * @param bool $close Whether the session ends.
     */
    public static function submitted(
        \stdClass $row,
        string $submissionid,
        \stdClass $answer,
        array $result,
        int $attemptid,
        bool $close
    ): void {
        global $DB;
        $receipts = (array) json_decode((string) $row->receipts);
        $receipts[$submissionid] = $answer;
        $DB->update_record(self::TABLE, (object) [
            'id' => $row->id,
            'receipts' => json_encode(array_slice($receipts, -self::RECEIPTS, null, true)),
            'result' => json_encode($result),
            'attemptid' => $attemptid,
            'clientstate' => null,
            'state' => $close ? self::DONE : self::OPEN,
            'timesubmitted' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Number of attempts the learner still has, or null without a limit.
     *
     * @param \stdClass $config
     * @param int $instanceid
     * @param int $userid
     * @return int|null
     */
    public static function attempts_left(\stdClass $config, int $instanceid, int $userid): ?int {
        global $DB;
        if (!$config->maxattempts) {
            return null;
        }
        $used = $DB->count_records('h5pactivity_attempts', ['h5pactivityid' => $instanceid, 'userid' => $userid]);
        return max(0, $config->maxattempts - $used);
    }
}
