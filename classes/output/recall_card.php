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

use local_icpro\analytics\spaced_rep;

/**
 * Card with the daily repetition on the Dashboard.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recall_card {
    /**
     * Add the card when there is something to repeat.
     *
     * @param \moodle_page $page
     */
    public static function add(\moodle_page $page): void {
        global $OUTPUT, $USER;
        if (
            !spaced_rep::is_enabled() || !isloggedin() || isguestuser()
                || !has_capability('local/icpro:recall', \context_system::instance())
        ) {
            return;
        }
        $cards = spaced_rep::due($USER->id);
        if (!$cards) {
            return;
        }
        $region = in_array('content', $page->blocks->get_regions(), true) ? 'content' : $page->blocks->get_default_region();
        $block = new \block_contents(['class' => 'icpro-recall block card mb-3',
            'aria-label' => get_string('recall', 'local_icpro')]);
        $block->title = get_string('recall', 'local_icpro');
        $block->content = $OUTPUT->render_from_template('local_icpro/recall', [
            'count' => count($cards),
            'cards' => array_map(fn($card) => ['id' => (int) $card->id, 'question' => $card->question, 'answer' => $card->answer,
                'course' => format_string(get_course($card->courseid)->shortname, true, ['escape' => false])], $cards),
        ]);
        $page->blocks->add_fake_block($block, $region);
        $page->requires->js_call_amd('local_icpro/recall', 'init');
    }
}
