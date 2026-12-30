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
 * Repeatable random numbers: the same seed always gives the same sequence, on every PHP version.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class random {
    /** @var int Numbers drawn so far. */
    private int $counter = 0;

    /**
     * Constructor.
     *
     * @param int $seed
     * @param string $purpose Separates sequences that share a seed.
     */
    public function __construct(
        /** @var int Seed of the sequence. */
        private int $seed,
        /** @var string Purpose of the sequence. */
        private string $purpose = ''
    ) {
    }

    /**
     * Next whole number between two limits, both included.
     *
     * @param int $min
     * @param int $max
     * @return int
     */
    public function between(int $min, int $max): int {
        if ($max <= $min) {
            return $min;
        }
        $hash = hash_hmac('sha256', $this->seed . '|' . $this->purpose . '|' . $this->counter++, self::secret());
        return $min + (int) (hexdec(substr($hash, 0, 12)) % ($max - $min + 1));
    }

    /**
     * Shuffled copy of a list.
     *
     * @param array $list
     * @return array
     */
    public function shuffle(array $list): array {
        $list = array_values($list);
        for ($i = count($list) - 1; $i > 0; $i--) {
            $j = $this->between(0, $i);
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        }
        return $list;
    }

    /**
     * Secret of the site, so that nobody can calculate the numbers of an attempt from its seed.
     *
     * @return string
     */
    private static function secret(): string {
        return (string) (get_config('local_icpro', 'secret') ?: self::create_secret());
    }

    /**
     * Create the secret once. Attempts are marked with it later, so two requests must never get different ones.
     *
     * @return string
     */
    public static function create_secret(): string {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('local_icpro')->get_lock('secret', 15);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'local_icpro');
        }
        try {
            $secret = $DB->get_field('config_plugins', 'value', ['plugin' => 'local_icpro', 'name' => 'secret']);
            if (!$secret) {
                $secret = random_string(64);
                set_config('secret', $secret, 'local_icpro');
            }
            return $secret;
        } finally {
            $lock->release();
        }
    }
}
