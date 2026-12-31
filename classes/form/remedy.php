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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Material for learners who gave a wrong answer.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remedy extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'entry');
        $mform->setType('entry', PARAM_INT);
        $mform->addElement('text', 'title', get_string('remedy_title', 'local_icpro'), ['maxlength' => 255, 'size' => 50]);
        $mform->setType('title', PARAM_RAW_TRIMMED);
        $mform->addRule('title', null, 'required', null, 'client');
        // A menu prints its texts as they are.
        $parts = array_map('s', $this->_customdata['parts']);
        $mform->addElement('select', 'subcontent', get_string('remedy_part', 'local_icpro'), $parts);
        $mform->addElement('text', 'minpercent', get_string('remedy_min', 'local_icpro'), ['size' => 4]);
        $mform->setType('minpercent', PARAM_INT);
        $mform->setDefault('minpercent', 100);
        $mform->addHelpButton('minpercent', 'remedy_min', 'local_icpro');
        $mform->addElement('editor', 'content', get_string('remedy_text', 'local_icpro'), ['rows' => 6]);
        $mform->setType('content', PARAM_RAW);
        $mform->addElement(
            'select',
            'contentid',
            get_string('remedy_item', 'local_icpro'),
            [0 => get_string('none')] + $this->_customdata['items']
        );
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (\local_icpro\local\text::title($data['title']) === '') {
            $errors['title'] = get_string('required');
        }
        if (!$data['contentid'] && trim(strip_tags($data['content']['text'], '<img><video><audio><iframe>')) === '') {
            $errors['content'] = get_string('remedy_empty', 'local_icpro');
        }
        return $errors;
    }
}
