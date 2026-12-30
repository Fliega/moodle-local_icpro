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
use local_icpro\live\session_manager;

/**
 * Move a live round on.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class live_control extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'liveid' => new external_value(PARAM_INT, 'Live round'),
            'action' => new external_value(PARAM_ALPHA, 'next, reveal, end or remove'),
            'playerid' => new external_value(PARAM_INT, 'Player to remove', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Move a live round on.
     *
     * @param int $liveid
     * @param string $action
     * @param int $playerid
     * @return array
     */
    public static function execute(int $liveid, string $action, int $playerid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'liveid' => $liveid,
            'action' => $action,
            'playerid' => $playerid,
        ]);
        global $USER;
        $live = session_manager::get($params['liveid']);
        self::module($live->cmid, 'local/icpro:hostlive');
        if ($live->hostid !== (int) $USER->id) {
            throw new \moodle_exception('error_livehost', 'local_icpro');
        }
        if (!in_array($params['action'], ['next', 'reveal', 'end', 'remove'], true)) {
            throw new \invalid_parameter_exception('action');
        }
        if ($params['action'] === 'remove') {
            session_manager::remove_player($live, $params['playerid']);
        } else {
            $live = session_manager::control($live, $params['action']);
        }
        return ['state' => $live->state];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_INT, 'New state'),
        ]);
    }
}
