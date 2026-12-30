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

use local_icpro\studio\ai_builder;
use local_icpro\studio\material;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Material and wishes for new content.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class studio extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'courseid');
        $mform->setType('courseid', PARAM_INT);
        $mform->addElement('text', 'title', get_string('studio_title', 'local_icpro'), ['maxlength' => 150, 'size' => 50]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addElement('select', 'source', get_string('studio_source', 'local_icpro'), [
            'text' => get_string('studio_text', 'local_icpro'),
            'file' => get_string('studio_file', 'local_icpro'),
            'url' => get_string('studio_url', 'local_icpro'),
        ]);
        $mform->addElement('textarea', 'text', get_string('studio_text', 'local_icpro'), ['rows' => 10, 'cols' => 70]);
        $mform->setType('text', PARAM_RAW);
        $mform->hideIf('text', 'source', 'neq', 'text');
        $mform->addElement(
            'filepicker',
            'file',
            get_string('studio_file', 'local_icpro'),
            null,
            ['accepted_types' => material::TYPES, 'maxbytes' => 52428800]
        );
        $mform->hideIf('file', 'source', 'neq', 'file');
        $mform->addElement('text', 'url', get_string('studio_url', 'local_icpro'), ['size' => 60]);
        $mform->setType('url', PARAM_URL);
        $mform->hideIf('url', 'source', 'neq', 'url');
        $numbers = array_combine(range(0, ai_builder::MAXITEMS, 5), range(0, ai_builder::MAXITEMS, 5));
        $mform->addElement('select', 'questions', get_string('studio_questions', 'local_icpro'), $numbers);
        $mform->setDefault('questions', 10);
        $mform->addElement('select', 'cards', get_string('studio_cards', 'local_icpro'), $numbers);
        $mform->addElement(
            'select',
            'language',
            get_string('studio_language', 'local_icpro'),
            ['' => get_string('studio_samelanguage', 'local_icpro')] + get_string_manager()->get_list_of_translations()
        );
        $this->add_action_buttons(false, get_string('studio_create', 'local_icpro'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $source = $data['source'];
        if ($source === 'text' && \core_text::strlen(trim($data['text'])) < 100) {
            $errors['text'] = get_string('error_materialshort', 'local_icpro');
        } else if ($source === 'file' && !$this->get_draft_files('file')) {
            $errors['file'] = get_string('required');
        } else if ($source === 'url' && !preg_match('~^https?://~i', $data['url'])) {
            $errors['url'] = get_string('error_material', 'local_icpro');
        }
        if (!$data['questions'] && !$data['cards']) {
            $errors['questions'] = get_string('studio_nothing', 'local_icpro');
        }
        return $errors;
    }

    /**
     * Uploaded file.
     *
     * @return \stored_file|null
     */
    public function file(): ?\stored_file {
        $files = $this->get_draft_files('file');
        return $files ? reset($files) : null;
    }
}
