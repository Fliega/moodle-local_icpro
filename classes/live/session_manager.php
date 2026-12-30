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

namespace local_icpro\live;

use local_icpro\local\package;

/**
 * Live rounds: people join with a number, everybody answers at the same time, and a podium closes the round.
 *
 * Phones ask for news every 1.5 seconds. Everything they share comes from the cache, so that a full room costs the
 * database almost nothing.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_manager {
    /** @var string Table of the rounds. */
    private const TABLE = 'local_icpro_live';

    /** @var int People are joining. */
    public const LOBBY = 0;
    /** @var int A question is open. */
    public const QUESTION = 1;
    /** @var int The right answer is shown. */
    public const REVEAL = 2;
    /** @var int The podium is shown. */
    public const PODIUM = 3;
    /** @var int The round is over. */
    public const ENDED = 4;

    /** @var int Most people in a round. */
    private const MAXPLAYERS = 2000;

    /** @var float Seconds an answer may be late, because the network needs time. */
    private const GRACE = 1.5;

    /** @var int A round ends by itself after this time. */
    private const LIFETIME = 14400;

    /**
     * Start a round.
     *
     * @param \cm_info $cm
     * @param int $seconds Time for each question.
     * @return \stdClass
     */
    public static function create(\cm_info $cm, int $seconds): \stdClass {
        global $DB, $USER;
        $file = package::of_activity($cm->id);
        $content = $file ? package::read($file) : null;
        if ($content) {
            $config = \local_icpro\local\config::get($cm->id);
            \local_icpro\shield\json_sanitizer::personalise(
                $content->params,
                $content->library,
                $config,
                random_int(1, 2147483646)
            );
        }
        $questions = $content ? question_source::find($content->params, $content->library) : [];
        if (!$questions) {
            throw new \moodle_exception('error_livequestions', 'local_icpro');
        }
        $running = [$cm->id, $USER->id, self::ENDED];
        foreach ($DB->get_records_select(self::TABLE, 'cmid = ? AND hostid = ? AND state < ?', $running) as $old) {
            self::end((int) $old->id);
        }
        $id = $DB->insert_record(self::TABLE, (object) [
            'cmid' => $cm->id,
            'hostid' => $USER->id,
            'pin' => self::free_pin(),
            'state' => self::LOBBY,
            'position' => 0,
            'seconds' => min(300, max(5, $seconds)),
            'questions' => json_encode($questions, JSON_UNESCAPED_UNICODE),
            'timecreated' => time(),
        ]);
        return self::get($id);
    }

    /**
     * Number that no running round uses.
     *
     * @return string
     */
    private static function free_pin(): string {
        global $DB;
        do {
            $pin = (string) random_int(100000, 999999);
        } while ($DB->record_exists_select(self::TABLE, 'pin = ? AND state < ?', [$pin, self::ENDED]));
        return $pin;
    }

    /**
     * Cache of the rounds.
     *
     * @return \cache
     */
    private static function cache(): \cache {
        return \cache::make('local_icpro', 'live');
    }

    /**
     * A round, from the cache if possible.
     *
     * @param int $id
     * @return \stdClass With questions as a list, begun (exact start of the question) and version.
     */
    public static function get(int $id): \stdClass {
        global $DB;
        $live = self::cache()->get($id);
        if (!$live) {
            $live = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
            $live = self::prepare($live);
            self::cache()->set($id, $live);
        }
        return $live;
    }

    /**
     * Row with whole numbers and a list of questions.
     *
     * @param \stdClass $live
     * @param float|null $begun
     * @return \stdClass
     */
    private static function prepare(\stdClass $live, ?float $begun = null): \stdClass {
        foreach (['id', 'cmid', 'hostid', 'state', 'position', 'seconds', 'itemstart', 'timecreated'] as $name) {
            $live->$name = (int) $live->$name;
        }
        $live->questions = json_decode($live->questions, true);
        $live->begun = $begun ?? (float) $live->itemstart;
        return $live;
    }

    /**
     * Running round for a number.
     *
     * @param string $pin
     * @return \stdClass|null
     */
    public static function by_pin(string $pin): ?\stdClass {
        global $DB;
        $id = $DB->get_field_select(
            self::TABLE,
            'id',
            'pin = ? AND state < ? AND timecreated > ?',
            [$pin, self::ENDED, time() - self::LIFETIME]
        );
        return $id ? self::get((int) $id) : null;
    }

    /**
     * Change a round.
     *
     * @param \stdClass $live
     * @param array $values
     * @return \stdClass
     */
    private static function change(\stdClass $live, array $values): \stdClass {
        global $DB;
        $begun = microtime(true);
        $DB->update_record(self::TABLE, (object) (['id' => $live->id] + $values));
        $row = $DB->get_record(self::TABLE, ['id' => $live->id], '*', MUST_EXIST);
        $row = self::prepare($row, isset($values['itemstart']) ? $begun : $live->begun);
        self::cache()->set($row->id, $row);
        return $row;
    }

    /**
     * Move the round on: the next question, its answer, the podium, the end.
     *
     * @param \stdClass $live
     * @param string $action next, reveal or end.
     * @return \stdClass
     */
    public static function control(\stdClass $live, string $action): \stdClass {
        if ($live->state === self::ENDED) {
            return $live;
        }
        if ($action === 'end') {
            self::end($live->id);
            return self::get($live->id);
        }
        if ($action === 'reveal') {
            return $live->state === self::QUESTION ? self::change($live, ['state' => self::REVEAL]) : $live;
        }
        if ($live->state === self::QUESTION) {
            return $live;
        }
        $position = $live->state === self::LOBBY ? 0 : $live->position + 1;
        if ($live->state === self::PODIUM || $position >= count($live->questions)) {
            return self::change($live, ['state' => self::PODIUM]);
        }
        return self::change($live, ['state' => self::QUESTION, 'position' => $position, 'itemstart' => time()]);
    }

    /**
     * End a round.
     *
     * @param int $id
     */
    public static function end(int $id): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) ['id' => $id, 'state' => self::ENDED, 'timeended' => time()]);
        self::cache()->delete($id);
    }

    /**
     * Delete a round with everything in it.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_icpro_live_answer', ['liveid' => $id]);
        $DB->delete_records('local_icpro_live_player', ['liveid' => $id]);
        $DB->delete_records(self::TABLE, ['id' => $id]);
        self::cache()->delete($id);
    }

    /**
     * Join a round.
     *
     * @param \stdClass $live
     * @param int $userid
     * @param string $nickname
     */
    public static function join(\stdClass $live, int $userid, string $nickname): void {
        global $DB;
        $nickname = \core_text::substr(trim(preg_replace('/\s+/u', ' ', $nickname)), 0, 20);
        if ($nickname === '') {
            throw new \moodle_exception('error_nickname', 'local_icpro');
        }
        $lock = \local_icpro\local\session::lock($live->cmid, 0);
        try {
            $players = $DB->get_records_menu('local_icpro_live_player', ['liveid' => $live->id], '', 'userid, nickname');
            if (isset($players[$userid])) {
                return;
            }
            if (count($players) >= self::MAXPLAYERS) {
                throw new \moodle_exception('error_livefull', 'local_icpro');
            }
            $used = array_map([\core_text::class, 'strtolower'], $players);
            $name = $nickname;
            for ($i = 2; in_array(\core_text::strtolower($name), $used, true); $i++) {
                $name = "$nickname $i";
            }
            $DB->insert_record('local_icpro_live_player', (object) ['liveid' => $live->id, 'userid' => $userid,
                'nickname' => $name, 'score' => 0, 'timecreated' => time()]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Take somebody out of a round, for example because of the name.
     *
     * @param \stdClass $live
     * @param int $playerid
     */
    public static function remove_player(\stdClass $live, int $playerid): void {
        global $DB;
        $userid = $DB->get_field('local_icpro_live_player', 'userid', ['id' => $playerid, 'liveid' => $live->id]);
        if ($userid) {
            $DB->delete_records('local_icpro_live_answer', ['liveid' => $live->id, 'userid' => $userid]);
            $DB->delete_records('local_icpro_live_player', ['id' => $playerid]);
        }
    }

    /**
     * Take an answer.
     *
     * @param \stdClass $live
     * @param int $userid
     * @param int $position Number of the question the phone shows.
     * @param int[] $chosen
     * @return bool Whether it counts.
     */
    public static function answer(\stdClass $live, int $userid, int $position, array $chosen): bool {
        global $DB;
        $elapsed = microtime(true) - $live->begun;
        if ($live->state !== self::QUESTION || $position !== $live->position || $elapsed > $live->seconds + self::GRACE) {
            return false;
        }
        $question = $live->questions[$position];
        $chosen = array_values(array_unique(array_intersect($chosen, array_keys($question['options']))));
        sort($chosen);
        $playerid = $DB->get_field('local_icpro_live_player', 'id', ['liveid' => $live->id, 'userid' => $userid]);
        if (!$chosen || !$playerid) {
            return false;
        }
        $correct = $chosen === $question['correct'];
        $points = $correct ? self::points($elapsed, $live->seconds) : 0;
        try {
            $DB->insert_record('local_icpro_live_answer', (object) [
                'liveid' => $live->id,
                'userid' => $userid,
                'position' => $position,
                'response' => json_encode($chosen),
                'correct' => (int) $correct,
                'points' => $points,
                'elapsed' => (int) round(1000 * max(0, $elapsed)),
                'timecreated' => time(),
            ]);
        } catch (\dml_write_exception $e) {
            // The first answer counts.
            return false;
        }
        if ($points) {
            $DB->execute('UPDATE {local_icpro_live_player} SET score = score + ? WHERE id = ?', [$points, $playerid]);
        }
        return true;
    }

    /**
     * Points of a right answer: 1000 at once, 500 in the last second.
     *
     * @param float $elapsed
     * @param int $seconds
     * @return int
     */
    public static function points(float $elapsed, int $seconds): int {
        return (int) round(1000 * (1 - min(1, max(0, $elapsed / $seconds)) / 2));
    }

    /**
     * What everybody may see at this moment. The right answer comes only after the question.
     *
     * @param \stdClass $live
     * @return array
     */
    public static function public_state(\stdClass $live): array {
        $state = ['state' => $live->state, 'position' => $live->position, 'count' => count($live->questions),
            'seconds' => $live->seconds, 'left' => 0, 'text' => '', 'options' => [], 'single' => false,
            'correct' => []];
        if ($live->state === self::QUESTION || $live->state === self::REVEAL) {
            $question = $live->questions[$live->position];
            $state['text'] = $question['text'];
            $state['options'] = $question['options'];
            $state['single'] = count($question['correct']) === 1;
            if ($live->state === self::QUESTION) {
                $state['left'] = max(0, (int) ceil($live->seconds - (microtime(true) - $live->begun)));
            } else {
                $state['correct'] = $question['correct'];
            }
        }
        return $state;
    }

    /**
     * What the screen in the room needs in addition.
     *
     * @param \stdClass $live
     * @return array With players, answered, votes and ranking.
     */
    public static function host_state(\stdClass $live): array {
        global $DB;
        $players = $DB->get_records('local_icpro_live_player', ['liveid' => $live->id], 'score DESC, id', 'id, nickname, score');
        $votes = [];
        $answers = $DB->get_fieldset_select(
            'local_icpro_live_answer',
            'response',
            'liveid = ? AND position = ?',
            [$live->id, $live->position]
        );
        if ($live->state === self::QUESTION || $live->state === self::REVEAL) {
            $votes = array_fill(0, count($live->questions[$live->position]['options']), 0);
            foreach ($answers as $answer) {
                foreach (json_decode($answer) as $option) {
                    $votes[$option]++;
                }
            }
        }
        $ranking = match ($live->state) {
            self::LOBBY => array_slice($players, -60),
            self::REVEAL => array_slice($players, 0, 5),
            self::PODIUM => array_slice($players, 0, 10),
            default => [],
        };
        return [
            'players' => count($players),
            'answered' => count($answers),
            // While the question is open, the numbers would tell the others what to choose.
            'votes' => $live->state === self::REVEAL ? $votes : [],
            'ranking' => array_map(fn($player) => ['id' => (int) $player->id, 'name' => $player->nickname,
                'score' => (int) $player->score], array_values($ranking)),
        ];
    }

    /**
     * What a phone needs in addition.
     *
     * @param \stdClass $live
     * @param int $userid
     * @return array With joined, answered, points, score and rank.
     */
    public static function player_state(\stdClass $live, int $userid): array {
        global $DB;
        $player = $DB->get_record('local_icpro_live_player', ['liveid' => $live->id, 'userid' => $userid]);
        $state = ['joined' => (bool) $player, 'answered' => 0, 'points' => 0, 'score' => 0, 'rank' => 0];
        if (!$player) {
            return $state;
        }
        $answer = $DB->get_record('local_icpro_live_answer', ['liveid' => $live->id, 'userid' => $userid,
            'position' => $live->position]);
        $state['answered'] = (int) (bool) $answer;
        if ($live->state >= self::REVEAL) {
            $state['points'] = (int) ($answer->points ?? 0);
            $state['score'] = (int) $player->score;
            $state['rank'] = 1 + $DB->count_records_select(
                'local_icpro_live_player',
                'liveid = ? AND score > ?',
                [$live->id, $player->score]
            );
        }
        return $state;
    }

    /**
     * End rounds that nobody has closed.
     */
    public static function end_forgotten(): void {
        global $DB;
        $ids = $DB->get_fieldset_select(self::TABLE, 'id', 'state < ? AND timecreated < ?', [self::ENDED, time() - self::LIFETIME]);
        foreach ($ids as $id) {
            self::end((int) $id);
        }
    }
}
