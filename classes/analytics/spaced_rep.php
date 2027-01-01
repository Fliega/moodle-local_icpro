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

namespace local_icpro\analytics;

use local_icpro\local\config;

/**
 * Cards made of missed questions, repeated after growing intervals (SM-2).
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class spaced_rep {
    /** @var string Table of the cards. */
    private const TABLE = 'local_icpro_recall';

    /** @var int Most cards of one person. */
    private const MAXCARDS = 2000;

    /** @var int Cards of one day: about two minutes. */
    public const DAILY = 12;

    /** @var int[] Quality of a review in SM-2 by button. */
    public const RATINGS = ['again' => 1, 'hard' => 3, 'good' => 4, 'easy' => 5];

    /**
     * Whether the site offers the cards.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return config::site_enabled() && get_config('local_icpro', 'recall');
    }

    /**
     * Make cards of missed questions.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @param \stdClass[] $items With id, question, raw and max.
     */
    public static function learn(\cm_info $cm, int $userid, array $items): void {
        global $DB;
        if (!self::is_enabled()) {
            return;
        }
        $free = self::MAXCARDS - $DB->count_records(self::TABLE, ['userid' => $userid]);
        foreach ($items as $item) {
            if (!$item->question || !$item->max || $item->raw >= $item->max) {
                continue;
            }
            $prompt = $item->question->prompt();
            $answer = implode("\n", array_filter($item->question->solutions(), fn($text) => trim($text) !== ''));
            if ($prompt === '' || $answer === '') {
                continue;
            }
            $hash = sha1($cm->id . '/' . $item->id);
            $card = ['question' => \core_text::substr($prompt, 0, 4000), 'answer' => \core_text::substr($answer, 0, 4000),
                'repetitions' => 0, 'intervaldays' => 0, 'nextreview' => time()];
            $id = $DB->get_field(self::TABLE, 'id', ['userid' => $userid, 'itemhash' => $hash]);
            if ($id) {
                $DB->update_record(self::TABLE, (object) ($card + ['id' => $id]));
            } else if ($free-- > 0) {
                $DB->insert_record(self::TABLE, (object) ($card + ['userid' => $userid, 'courseid' => $cm->course,
                    'cmid' => $cm->id, 'itemhash' => $hash, 'easiness' => 2.5, 'timecreated' => time()]));
            }
        }
    }

    /**
     * Cards for today. Cards of activities the person cannot open any more stay away.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    public static function due(int $userid): array {
        global $DB;
        $done = $DB->count_records_select(self::TABLE, 'userid = ? AND timereviewed >= ?', [$userid, usergetmidnight(time())]);
        if ($done >= self::DAILY) {
            return [];
        }
        // Cards of a finished course wait for ever, so they are left out before the list is cut.
        $where = 'userid = ? AND nextreview <= ?';
        $activities = $DB->get_records_sql_menu(
            'SELECT cmid, MAX(courseid) FROM {' . self::TABLE . "} WHERE $where GROUP BY cmid",
            [$userid, time()]
        );
        $open = array_filter(
            array_keys($activities),
            fn($cmid) => self::may_show((int) $activities[$cmid], (int) $cmid, $userid)
        );
        if (!$open) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($open);
        return array_values($DB->get_records_select(
            self::TABLE,
            "$where AND cmid $insql",
            array_merge([$userid, time()], $params),
            'nextreview, id',
            '*',
            0,
            self::DAILY - $done
        ));
    }

    /**
     * Whether cards of an activity may be shown.
     *
     * @param int $courseid
     * @param int $cmid
     * @param int $userid
     * @return bool
     */
    private static function may_show(int $courseid, int $cmid, int $userid): bool {
        try {
            $cm = get_fast_modinfo($courseid, $userid)->get_cm($cmid);
        } catch (\moodle_exception $e) {
            return false;
        }
        $config = config::get($cmid);
        return $cm->uservisible && (!$config->shield || $config->reveal)
            && can_access_course($cm->get_course(), $userid, '', true);
    }

    /**
     * Note how well a card was remembered, and choose the next day.
     *
     * @param int $userid
     * @param int $id
     * @param string $rating Key of RATINGS.
     * @return int Days until the next time.
     */
    public static function rate(int $userid, int $id, string $rating): int {
        global $DB;
        $card = $DB->get_record(self::TABLE, ['id' => $id, 'userid' => $userid], '*', MUST_EXIST);
        [$easiness, $repetitions, $interval] = self::next(
            (float) $card->easiness,
            (int) $card->repetitions,
            (int) $card->intervaldays,
            self::RATINGS[$rating]
        );
        $DB->update_record(self::TABLE, (object) [
            'id' => $card->id,
            'easiness' => $easiness,
            'repetitions' => $repetitions,
            'intervaldays' => $interval,
            'nextreview' => usergetmidnight(time()) + $interval * DAYSECS,
            'timereviewed' => time(),
        ]);
        return $interval;
    }

    /**
     * One step of SM-2.
     *
     * @param float $easiness
     * @param int $repetitions
     * @param int $interval Days.
     * @param int $quality From 0 to 5.
     * @return array New easiness, repetitions and interval.
     */
    public static function next(float $easiness, int $repetitions, int $interval, int $quality): array {
        if ($quality < 3) {
            return [max(1.3, $easiness - 0.2), 0, 1];
        }
        $intervals = [0 => 1, 1 => 6];
        $interval = $intervals[$repetitions] ?? (int) ceil($interval * $easiness);
        $easiness = max(1.3, $easiness + 0.1 - (5 - $quality) * (0.08 + (5 - $quality) * 0.02));
        return [round($easiness, 3), $repetitions + 1, min(365, $interval)];
    }
}
