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
use local_icpro\local\lockdown;
use local_icpro\local\milestones;
use local_icpro\local\result_listener;

/**
 * Stores what happens in the player.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class telemetry {
    /** @var int Largest request, in bytes. */
    public const MAXSIZE = 262144;

    /** @var int Most events of one session. */
    private const MAXEVENTS = 5000;

    /** @var string[] Learning events. */
    public const VERBS = ['opened', 'played', 'paused', 'seeked', 'ended', 'progressed', 'interacted', 'answered', 'clicked',
        'completed', 'submitted', 'remedied', 'resumed'];

    /**
     * Store events.
     *
     * @param \stdClass $config
     * @param \stdClass $session
     * @param array $events Objects of the browser.
     * @return int Number of stored events.
     */
    public static function record(\stdClass $config, \stdClass $session, array $events): int {
        global $DB;
        $events = array_filter($events, fn($event) => is_object($event) && is_string($event->type ?? null));
        $free = self::MAXEVENTS - $DB->count_records('local_icpro_telemetry', ['sessionid' => $session->id])
            - $DB->count_records('local_icpro_integrity', ['sessionid' => $session->id]);
        $learning = $integrity = [];
        foreach (array_slice($events, 0, max(0, $free)) as $event) {
            $common = [
                'cmid' => $session->cmid,
                'userid' => $session->userid,
                'sessionid' => $session->id,
                // Events may have waited for the network. The browser tells how long, because its clock can be wrong.
                'timecreated' => max($session->timecreated, time() - max(0, self::whole($event->age ?? 0))),
            ];
            if (isset(lockdown::EVENTS[$event->type])) {
                if ($config->lockdown || in_array($event->type, ['offline', 'offlinesync'], true)) {
                    $integrity[] = (object) ($common + [
                        'eventtype' => $event->type,
                        'severity' => lockdown::EVENTS[$event->type],
                        'duration' => max(0, min(DAYSECS, self::whole($event->duration ?? 0))),
                    ]);
                }
            } else if ($event->type === 'watched') {
                self::watched($session, $event);
            } else if ($config->telemetry && in_array($event->type, self::VERBS, true)) {
                $learning[] = (object) ($common + self::details($event, (bool) $config->shield));
            }
        }
        if (!config::single_submission($config)) {
            result_listener::parts_answered($config, $session, array_filter($events, fn($event) => $event->type === 'answered'));
        }
        $DB->insert_records('local_icpro_telemetry', $learning);
        $DB->insert_records('local_icpro_integrity', $integrity);
        return count($learning) + count($integrity);
    }

    /**
     * Fields of a learning event.
     *
     * @param \stdClass $event
     * @param bool $shielded Then the marks of the browser mean nothing.
     * @return array
     */
    private static function details(\stdClass $event, bool $shielded): array {
        $id = $event->subcontent ?? null;
        $response = $event->response ?? null;
        $max = $shielded ? null : ($event->max ?? null);
        return [
            'subcontent' => is_string($id) && preg_match('/^[\w-]{1,64}$/', $id) ? $id : null,
            'verb' => $event->type,
            'mediatime' => is_numeric($event->time ?? null) ? max(0, min(DAYSECS, (int) $event->time)) : null,
            'response' => is_scalar($response) ? \core_text::substr(fix_utf8((string) $response), 0, 2000) : null,
            'rawscore' => is_numeric($max) ? max(0, min(100000, self::whole($event->raw ?? 0))) : null,
            'maxscore' => is_numeric($max) ? max(0, min(100000, (int) $max)) : null,
        ];
    }

    /**
     * Whole number from a value of the browser.
     *
     * @param mixed $value
     * @return int
     */
    private static function whole($value): int {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * Share of a video that the learner has really seen. It cannot grow faster than time passes.
     *
     * @param \stdClass $session
     * @param \stdClass $event With time (seconds seen) and max (length of the video).
     */
    private static function watched(\stdClass $session, \stdClass $event): void {
        $length = self::whole($event->max ?? 0);
        if ($length <= 0) {
            return;
        }
        // Twice the time allows for a higher speed.
        $possible = 2 * (time() - $session->timecreated) + 10;
        $seen = min(self::whole($event->time ?? 0), $possible, $length);
        $id = is_string($event->subcontent ?? null) && preg_match('/^[\w-]{1,64}$/', $event->subcontent) ? $event->subcontent : '';
        $before = milestones::has_reached($session->cmid, $session->userid, $id, 0, $seen / $length);
        milestones::reached($session->cmid, $session->userid, $id, null, $seen / $length);
        if (!$before) {
            milestones::notify(get_fast_modinfo(self::course_of($session->cmid))->get_cm($session->cmid), $session->userid);
        }
    }

    /**
     * Course of an activity.
     *
     * @param int $cmid
     * @return int
     */
    private static function course_of(int $cmid): int {
        global $DB;
        return (int) $DB->get_field('course_modules', 'course', ['id' => $cmid], MUST_EXIST);
    }

    /**
     * Whether the events of an activity are kept at all.
     *
     * @param \stdClass $config
     * @return bool
     */
    public static function is_active(\stdClass $config): bool {
        return $config->telemetry || $config->lockdown !== config::LOCKDOWN_OFF;
    }
}
