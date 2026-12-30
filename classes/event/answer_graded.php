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

namespace local_icpro\event;

/**
 * An open answer was graded by hand.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_graded extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['objecttable'] = 'local_icpro_submission';
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_answergraded', 'local_icpro');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' graded an open answer of the user with id '$this->relateduserid' "
            . "in the activity with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/icpro/grade.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Table of the object in a backup.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'local_icpro_submission', 'restore' => 'local_icpro_submission'];
    }
}
