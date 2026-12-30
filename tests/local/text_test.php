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
 * Typed texts, and the texts of the scripts.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\local\text
 */
final class text_test extends \basic_testcase {
    /**
     * Tags go, other signs stay.
     */
    public function test_plain(): void {
        $this->assertSame('p<0.05 & a > b', text::plain('  p<0.05 & a > b ', 100));
        $this->assertSame('bold', text::plain('<b>bold</b><script src="x">', 100));
        $this->assertSame('x', text::plain('<<b>b>x', 100));
        $this->assertSame('Žofie', text::plain('Žofie Nováková', 5));
        $this->assertSame('', text::plain('', 5));
    }

    /**
     * Every text that the player loads is in the language file and takes the values it is given.
     */
    public function test_texts_of_the_player(): void {
        $source = file_get_contents(__DIR__ . '/../../amd/src/texts.js');
        $this->assertGreaterThan(20, preg_match_all("~^    '(\w+)': \[(.*?)\],~m", $source, $found, PREG_SET_ORDER));
        foreach ($found as [, $key, $values]) {
            $this->assertTrue(get_string_manager()->string_exists($key, 'local_icpro'), $key);
            preg_match_all("~'(\w+)'~", $values, $names);
            $names = array_map(fn($name) => $name === 'a' ? '{$a}' : '{$a->' . $name . '}', $names[1]);
            preg_match_all('~\{\$a[^}]*\}~', get_string_manager()->load_component_strings('local_icpro', 'en')[$key], $used);
            $this->assertEqualsCanonicalizing($names, array_unique($used[0]), $key);
        }
    }
}
