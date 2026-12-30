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

namespace local_icpro\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_icpro\analytics\spaced_rep;

/**
 * Note how well a card was remembered.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rate_card extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Card'),
            'rating' => new external_value(PARAM_ALPHA, 'again, hard, good or easy'),
        ]);
    }

    /**
     * Note how well a card was remembered.
     *
     * @param int $id
     * @param string $rating
     * @return array
     */
    public static function execute(int $id, string $rating): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'id' => $id,
            'rating' => $rating,
        ]);
        global $USER;
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/icpro:recall', $context);
        if (!isset(spaced_rep::RATINGS[$params['rating']]) || !spaced_rep::is_enabled()) {
            throw new \invalid_parameter_exception('rating');
        }
        return ['days' => spaced_rep::rate($USER->id, $params['id'], $params['rating'])];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'days' => new external_value(PARAM_INT, 'Days until the card comes again'),
        ]);
    }
}
