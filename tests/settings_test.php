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

namespace local_icpro;

/**
 * Site administration as people with different rights see it.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class settings_test extends \advanced_testcase {
    /**
     * Managers have no right to configure the site. Their menu has the page for many activities, and nobody gets a message.
     */
    public function test_menu_of_people(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $manager = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        $people = [[$manager, true, false], [$this->getDataGenerator()->create_user(), false, false], [get_admin(), true, true]];
        foreach ($people as [$person, $bulk, $settings]) {
            $this->setUser($person);
            $root = admin_get_root(true, true);
            $this->assertDebuggingNotCalled();
            $this->assertSame($bulk, (bool) $root->locate('local_icpro_bulk')?->check_access());
            $this->assertSame($settings, (bool) $root->locate('local_icpro_settings')?->check_access());
        }
    }
}
