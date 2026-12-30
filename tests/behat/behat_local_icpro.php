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
