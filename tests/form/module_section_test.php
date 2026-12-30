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

namespace local_icpro\form;

/**
 * Tests of the section in the settings of an activity.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\form\module_section
 * @covers \local_icpro\local\package
 */
final class module_section_test extends \advanced_testcase {
    /**
     * Activity whose only question has a certain text.
     *
     * @param string $text
     * @return \cm_info
     */
    private function activity(string $text): \cm_info {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        $question = $generator->truefalse('q');
        $question['params']['question'] = $text;
        return $generator->activity($this->getDataGenerator()->create_course(), $generator->question_set([$question]));
    }

    /**
     * Formulas that are switched off give a warning, broken ones an error.
     */
    public function test_formulas(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $save = function (\cm_info $cm, int $formulas): array {
            module_section::save((object) ['coursemodule' => $cm->id, 'modulename' => 'h5pactivity',
                'icpro_formulas' => $formulas, 'icpro_shield' => 0, 'icpro_poolmode' => 0]);
            return \core\notification::fetch();
        };
        $cm = $this->activity('<p>{{a = rand(2, 9)}} leaves</p>');
        $this->assertCount(1, $save($cm, 0));
        $this->assertCount(0, $save($cm, 1));
        $this->assertCount(0, $save($this->activity('<p>Three leaves, {{ not a formula }}</p>'), 0));

        foreach (['{{a = rand(2, 9)}} and {{a * 2}}' => [], '{{a = rand(2, }}' => ['icpro_formulas']] as $text => $expected) {
            $file = \local_icpro\local\package::of_activity($this->activity('<p>' . $text . '</p>')->id);
            $draft = file_get_unused_draft_itemid();
            get_file_storage()->create_file_from_storedfile(['contextid' => \context_user::instance(get_admin()->id)->id,
                'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft], $file);
            $data = ['packagefile' => $draft, 'icpro_formulas' => 1, 'icpro_shield' => 0, 'icpro_poolmode' => 0,
                'icpro_lockdown' => 0];
            $this->assertSame($expected, array_keys(module_section::validate($data)));
            $this->assertSame([], module_section::validate(['icpro_formulas' => 0] + $data));
        }
    }
}
