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

namespace local_icpro\output;

/**
 * Colours of the organisation on the buttons of H5P.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\output\brand
 */
final class brand_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    /** @var \local_icpro_generator Generator of the plugin. */
    private \local_icpro_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
    }

    /**
     * Texts on the buttons can be read on each colour, also while the mouse is over them.
     */
    public function test_contrast(): void {
        foreach (['#ffee00', '#003366', '#7f7f7f', '#767676', '#ff0000', '#00aa55', '#000000', '#ffffff'] as $color) {
            foreach ([$color, brand::shade($color, 0.85)] as $background) {
                $this->assertGreaterThanOrEqual(4.5, brand::contrast($background, brand::text_color($background)), $background);
            }
        }
        $this->assertEqualsWithDelta(21, brand::contrast('#000000', '#ffffff'), 0.001);
        $this->assertSame('#ffffff', brand::shade('#ffffff', 2));
    }

    /**
     * A colour that is none leaves the design of H5P as it is, and does not get into the page.
     */
    public function test_css(): void {
        set_config('brandcss', '.own {color: red}', 'local_icpro');
        foreach (['', 'red', '#fff', '#123456; } body {display: none'] as $wrong) {
            set_config('brandcolor', $wrong, 'local_icpro');
            $this->assertSame('.own {color: red}', brand::css());
        }
        set_config('brandcolor', '#FFEE00', 'local_icpro');
        $this->assertStringContainsString('background: #FFEE00; color: #000000', brand::css());
        $this->assertStringEndsWith('.own {color: red}', brand::css());
    }
}
