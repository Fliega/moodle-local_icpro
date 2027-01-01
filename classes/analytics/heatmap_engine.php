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

use local_icpro\local\groups;

/**
 * Shows which parts of a video were watched, watched again and left.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class heatmap_engine {
    /** @var int Bars of one video. */
    private const BARS = 60;

    /** @var int Seconds after a start without a sign of an end, for sessions that broke off. */
    private const BROKEN = 15;

    /**
     * Heatmaps of all videos of an activity, for the people the current person may see.
     *
     * @param \cm_info $cm
     * @return array[] By id of the content, with length, viewers, bars and moments.
     */
    public static function all(\cm_info $cm): array {
        global $DB;
        [$groupsql, $params] = groups::sql($cm, 't.userid');
        $rows = $DB->get_recordset_sql("SELECT t.id, t.userid, t.sessionid, t.subcontent, t.verb, t.mediatime, t.response
              FROM {local_icpro_telemetry} t
             WHERE t.cmid = :cmid AND t.mediatime IS NOT NULL AND t.verb IN ('played', 'paused', 'seeked', 'ended')
                   AND $groupsql
          ORDER BY t.sessionid, t.id", $params + ['cmid' => $cm->id]);
        $sessions = [];
        foreach ($rows as $row) {
            $sessions[(string) $row->subcontent][$row->sessionid][] = $row;
        }
        $rows->close();
        return array_map([self::class, 'summarise'], $sessions);
    }

    /**
     * Heatmap of one video.
     *
     * @param array[] $sessions Events by session.
     * @return array
     */
    public static function summarise(array $sessions): array {
        $length = self::length($sessions);
        $views = $again = $left = array_fill(0, $length + 1, 0);
        $viewers = [];
        foreach ($sessions as $events) {
            $viewers[reset($events)->userid] = true;
            // Only the ends of the stretches are noted, so that many jumps in a long video cost no time.
            $steps = [];
            $last = null;
            foreach (self::stretches($events, $length) as [$from, $to]) {
                $steps[$from] = ($steps[$from] ?? 0) + 1;
                $steps[$to + 1] = ($steps[$to + 1] ?? 0) - 1;
                $last = max($last ?? 0, $to);
            }
            for ($second = $steps ? min(array_keys($steps)) : 0, $times = 0; $steps && $second <= $last; $second++) {
                $times += $steps[$second] ?? 0;
                $views[$second] += $times;
                $again[$second] += max(0, $times - 1);
            }
            // The last seconds are often a closing picture, so leaving there is no sign of anything.
            if ($last !== null && $last < 0.95 * $length) {
                $left[$last]++;
            }
        }
        return ['length' => $length, 'viewers' => count($viewers), 'bars' => self::bars($views, $again, $left, $length)];
    }

    /**
     * Length of a video. A single person with a wrong time does not stretch the chart of everybody.
     *
     * @param array[] $sessions Events by session.
     * @return int Seconds.
     */
    private static function length(array $sessions): int {
        $longest = [];
        foreach ($sessions as $events) {
            foreach ($events as $event) {
                $time = max((int) $event->mediatime, $event->verb === 'seeked' ? (int) $event->response : 0);
                $longest[$event->userid] = max($longest[$event->userid] ?? 1, min(telemetry::MAXTIME, $time));
            }
        }
        rsort($longest);
        return count($longest) > 2 && $longest[0] > 2 * $longest[1] ? $longest[1] : ($longest[0] ?? 1);
    }

    /**
     * Stretches of a video that were played in one session.
     *
     * @param \stdClass[] $events
     * @param int $length
     * @return array[] First and last second.
     */
    private static function stretches(array $events, int $length): array {
        $list = [];
        $from = null;
        foreach ($events as $event) {
            $time = min($length, (int) $event->mediatime);
            if ($event->verb === 'played') {
                $from ??= $time;
            } else if ($from !== null) {
                // A jump reports two places: response is where the person left, mediatime where they arrived. The first ends this
                // stretch, the second starts the next one.
                $end = $event->verb === 'seeked' ? min($length, (int) $event->response) : $time;
                if ($end >= $from) {
                    $list[] = [$from, $end];
                }
                $from = $event->verb === 'seeked' ? $time : null;
            }
        }
        if ($from !== null) {
            $list[] = [$from, min($length, $from + self::BROKEN)];
        }
        return $list;
    }

    /**
     * Bars for the page.
     *
     * @param int[] $views
     * @param int[] $again
     * @param int[] $left
     * @param int $length
     * @return array[] With from, to, views, again, left and share (of the highest bar, in percent).
     */
    private static function bars(array $views, array $again, array $left, int $length): array {
        $width = max(1, (int) ceil(($length + 1) / self::BARS));
        $bars = [];
        for ($from = 0; $from <= $length; $from += $width) {
            $bars[] = [
                'from' => $from,
                'to' => min($length, $from + $width - 1),
                'views' => max(array_slice($views, $from, $width)),
                'again' => max(array_slice($again, $from, $width)),
                'left' => array_sum(array_slice($left, $from, $width)),
            ];
        }
        $most = max(1, max(array_column($bars, 'views')));
        return array_map(fn($bar) => $bar + ['share' => (int) round(100 * $bar['views'] / $most)], $bars);
    }

    /**
     * Seconds as minutes and seconds.
     *
     * @param int $seconds
     * @return string
     */
    public static function clock(int $seconds): string {
        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
