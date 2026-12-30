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

/**
 * Data for browser tests.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_icpro_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'settings' => [
                'singular' => 'setting',
                'datagenerator' => 'settings',
                'required' => ['activity'],
                'switchids' => ['activity' => 'cmid'],
            ],
            'embedded questions' => [
                'singular' => 'embedded question',
                'datagenerator' => 'embedded_question',
                'required' => ['activity'],
                'switchids' => ['activity' => 'cmid'],
            ],
        ];
    }

    /**
     * Id of an activity.
     *
     * @param string $idnumber
     * @return int
     */
    protected function get_activity_id(string $idnumber): int {
        global $DB;
        return (int) $DB->get_field('course_modules', 'id', ['idnumber' => $idnumber], MUST_EXIST);
    }
}
