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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the frame of the player.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_icpro extends behat_base {
    /**
     * Pages of the plugin.
     *
     * Recognised pages: Join (page where learners enter the number of a live round).
     *
     * @param string $page
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        if (core_text::strtolower($page) === 'join') {
            return new moodle_url('/local/icpro/join.php');
        }
        throw new Exception('Unknown page: ' . $page);
    }

    /**
     * Pages of an activity, found by its id number.
     *
     * Recognised pages: Analytics, Grading, Help after mistakes, Live round (form that begins one), Screen (the last round).
     *
     * @param string $type
     * @param string $identifier
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        $cmid = $DB->get_field('course_modules', 'id', ['idnumber' => $identifier], MUST_EXIST);
        $files = ['analytics' => 'analytics', 'grading' => 'grade', 'help after mistakes' => 'remedy', 'live round' => 'live',
            'screen' => 'live'];
        $type = core_text::strtolower($type);
        if (!isset($files[$type])) {
            throw new Exception('Unknown page: ' . $type);
        }
        $params = ['id' => $cmid];
        if ($type === 'screen') {
            $params['live'] = $DB->get_field('local_icpro_live', 'MAX(id)', ['cmid' => $cmid], MUST_EXIST);
        }
        return new moodle_url('/local/icpro/' . $files[$type] . '.php', $params);
    }

    /**
     * Types the number that the screen in the room shows. It is a new one each time.
     *
     * @When /^I enter the number of the live round in "(?P<activity>[^"]*)"$/
     * @param string $activity Id number.
     */
    public function i_enter_the_number(string $activity): void {
        global $DB;
        $pin = $DB->get_field_sql('SELECT l.pin
              FROM {local_icpro_live} l
              JOIN {course_modules} cm ON cm.id = l.cmid
             WHERE cm.idnumber = ? AND l.state < 4', [$activity], MUST_EXIST);
        $this->execute('behat_forms::i_set_the_field_to', ['Number', substr($pin, 0, 3) . ' ' . substr($pin, 3)]);
    }

    /**
     * Checks that the frame is high enough to read what is in it. Text in a frame without height counts as visible.
     *
     * @Then /^the frame of the H5P should have a height$/
     */
    public function the_frame_should_have_a_height(): void {
        $this->spin(function (): bool {
            if ((int) $this->evaluate_script("document.querySelector('iframe.h5p-player').offsetHeight") < 60) {
                throw new ExpectationException('Nobody can see the content of the frame', $this->getSession());
            }
            return true;
        });
    }
}
