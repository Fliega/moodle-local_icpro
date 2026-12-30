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

namespace local_icpro\task;

/**
 * Sends a changed master to the activities that follow it.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_blueprint extends \core\task\adhoc_task {
    #[\Override]
    public function execute() {
        $data = $this->get_custom_data();
        $lock = \core\lock\lock_config::get_lock_factory('local_icpro')->get_lock('blueprint/' . $data->contentid, 60);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'local_icpro');
        }
        try {
            $changed = \local_icpro\studio\blueprints::sync((int) $data->contentid, (int) $data->cmid, (int) ($data->userid ?? 0));
            mtrace('Changed activities: ' . $changed);
        } finally {
            $lock->release();
        }
    }
}
