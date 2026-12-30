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
 * Test data for Interactive Content Pro.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_icpro_generator extends component_generator_base {
    /**
     * Part of an H5P.
     *
     * @param string $library
     * @param array $params
     * @param string $id Sub-content id.
     * @param string $title
     * @return array
     */
    public function part(string $library, array $params, string $id, string $title = ''): array {
        return ['library' => $library . ' 1.0', 'params' => $params, 'subContentId' => $id,
            'metadata' => ['title' => $title === '' ? $id : $title]];
    }

    /**
     * Multiple choice question with the first option as the right one.
     *
     * @param string $id
     * @param string $question
     * @param string[] $options
     * @return array
     */
    public function choice(string $id, string $question = 'Which one?', array $options = ['Right', 'Wrong', 'Also wrong']): array {
        $answers = [];
        foreach ($options as $index => $text) {
            $answers[] = ['text' => "<div>$text</div>", 'correct' => $index === 0,
                'tipsAndFeedback' => ['chosenFeedback' => "secret feedback $index"]];
        }
        return $this->part('H5P.MultiChoice', ['question' => "<p>$question</p>", 'answers' => $answers,
            'behaviour' => ['type' => 'auto', 'singlePoint' => false]], $id);
    }

    /**
     * True or false question.
     *
     * @param string $id
     * @param bool $correct
     * @return array
     */
    public function truefalse(string $id, bool $correct = true): array {
        return $this->part('H5P.TrueFalse', ['question' => '<p>Is it?</p>', 'correct' => $correct ? 'true' : 'false',
            'l10n' => ['trueText' => 'True', 'falseText' => 'False']], $id);
    }

    /**
     * Set of questions.
     *
     * @param array $questions
     * @return array
     */
    public function question_set(array $questions): array {
        return ['introPage' => ['showIntroPage' => false], 'questions' => $questions, 'endGame' => ['showResultPage' => true]];
    }

    /**
     * Package file with only what the plugin reads.
     *
     * @param array $params
     * @param string $library
     * @param string[] $files More content by path below "content/".
     * @return string Path.
     */
    public function package(array $params, string $library = 'H5P.QuestionSet', array $files = []): string {
        $path = make_request_directory() . '/test.h5p';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('h5p.json', json_encode(['title' => 'Test', 'language' => 'und', 'mainLibrary' => $library,
            'embedTypes' => ['iframe'], 'license' => 'U',
            'preloadedDependencies' => [['machineName' => $library, 'majorVersion' => 1, 'minorVersion' => 0]]]));
        $zip->addFromString('content/content.json', json_encode($params));
        foreach ($files as $name => $data) {
            $zip->addFromString('content/' . $name, $data);
        }
        $zip->close();
        return $path;
    }

    /**
     * H5P activity.
     *
     * @param stdClass $course
     * @param array $params Parameters of the H5P.
     * @param array $config Settings of the plugin.
     * @param array $record Fields of the activity.
     * @param string $library
     * @return cm_info
     */
    public function activity(
        stdClass $course,
        array $params,
        array $config = [],
        array $record = [],
        string $library = 'H5P.QuestionSet'
    ): cm_info {
        global $USER;
        $draft = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname(
            ['contextid' => context_user::instance($USER->id)->id, 'component' => 'user',
            'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/', 'filename' => 'test.h5p', 'userid' => $USER->id],
            $this->package($params, $library)
        );
        $activity = $this->datagenerator->create_module(
            'h5pactivity',
            $record + ['course' => $course->id, 'packagefile' => $draft]
        );
        if ($config) {
            \local_icpro\local\config::save((int) $activity->cmid, $config);
        }
        return get_fast_modinfo($course->id)->get_cm($activity->cmid);
    }

    /**
     * Settings of an activity, for browser tests.
     *
     * @param array $record With cmid.
     */
    public function create_settings(array $record): void {
        $cmid = (int) $record['cmid'];
        unset($record['cmid'], $record['activity']);
        \local_icpro\local\config::save($cmid, $record);
    }

    /**
     * Page with the sample question of core inside its text, for browser tests.
     *
     * @param array $record With cmid.
     */
    public function create_embedded_question(array $record): void {
        global $CFG, $DB;
        $cm = get_coursemodule_from_id('page', $record['cmid'], 0, false, MUST_EXIST);
        get_file_storage()->create_file_from_pathname(
            ['contextid' => context_module::instance($cm->id)->id, 'component' => 'mod_page', 'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'question.h5p', 'userid' => get_admin()->id],
            $CFG->dirroot . '/h5p/tests/fixtures/multiple-choice-2-6.h5p'
        );
        $html = '<div class="h5p-placeholder">@@PLUGINFILE@@/question.h5p</div>';
        $DB->set_field('page', 'content', $html, ['id' => $cm->instance]);
        \local_icpro\local\config::save((int) $cm->id, ['embedded' => 1, 'embeddedmax' => 20]);
        \local_icpro\gradebook\embedded_sync::settings_changed((int) $cm->id);
    }

    /**
     * Item of a content bank.
     *
     * @param context $context
     * @param array $params
     * @param string $name
     * @param string $library
     * @return int Id.
     */
    public function bank_item(context $context, array $params, string $name, string $library = 'H5P.QuestionSet'): int {
        global $DB, $USER;
        if (!$DB->record_exists('h5p_libraries', ['machinename' => $library])) {
            $this->datagenerator->get_plugin_generator('core_h5p')->create_library_record($library, $library, 1, 0);
        }
        $path = $this->package($params, $library);
        return (int) \local_icpro\studio\h5p_factory::to_content_bank($context, $path, $name, (int) $USER->id)->get_id();
    }

    /**
     * Answers of a learner as the browser sends them.
     *
     * @param string[] $responses By sub-content id.
     * @param int $item Number of the item.
     * @return stdClass
     */
    public function statements(array $responses, int $item = 0): stdClass {
        $list = [];
        foreach ($responses as $id => $response) {
            $list[] = ['verb' => ['id' => 'http://adlnet.gov/expapi/verbs/answered'],
                'object' => ['id' => 'http://localhost/x' . ($id === '' ? '' : '?subContentId=' . $id)],
                // What a browser says about points must never count.
                'result' => ['response' => $response, 'score' => ['raw' => 99, 'max' => 99, 'min' => 0, 'scaled' => 1]]];
        }
        return json_decode(json_encode((object) [$item => $list]));
    }
}
