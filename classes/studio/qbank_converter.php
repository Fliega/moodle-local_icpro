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

namespace local_icpro\studio;

use local_icpro\local\package;
use local_icpro\shield\content_tree;
use local_icpro\shield\type\question;

/**
 * Converts between the question bank and H5P.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qbank_converter {
    /** @var string[] Review options of a quiz. */
    private const REVIEW = ['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback',
        'rightanswer', 'overallfeedback'];

    /** @var int Most questions of one package. */
    private const LIMIT = 200;

    /** @var string[] Question types that can become H5P. */
    public const TYPES = ['multichoice', 'truefalse', 'shortanswer', 'numerical', 'gapselect', 'ddwtos', 'match', 'essay'];

    /**
     * Categories in and around a course.
     *
     * Since Moodle 5.0, categories belong to activities; before, they belonged to courses.
     *
     * @param \stdClass $course
     * @param string $capability
     * @return string[] Names by id.
     */
    public static function categories(\stdClass $course, string $capability): array {
        global $DB;
        $contexts = \context_course::instance($course->id)->get_parent_contexts(true);
        foreach (get_fast_modinfo($course)->get_cms() as $cm) {
            $contexts[$cm->context->id] = $cm->context;
        }
        $contexts = array_filter($contexts, fn($context) => has_capability($capability, $context));
        if (!$contexts) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($contexts), SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("SELECT c.id, c.name, c.contextid, COUNT(e.id) AS amount
              FROM {question_categories} c
         LEFT JOIN {question_bank_entries} e ON e.questioncategoryid = c.id
             WHERE c.parent <> 0 AND c.contextid $insql
          GROUP BY c.id, c.name, c.contextid, c.sortorder
          ORDER BY c.contextid, c.sortorder, c.id", $params);
        $menu = [];
        foreach ($rows as $row) {
            $context = $contexts[$row->contextid];
            $name = format_string($row->name, true, ['context' => $context, 'escape' => false]);
            $menu[$row->id] = $context->get_context_name(false, false, false) . ': ' . $name . ' (' . $row->amount . ')';
        }
        return $menu;
    }

    /**
     * Newest ready version of the questions of a category that can be converted.
     *
     * @param int $categoryid
     * @return string[] Names by question id.
     */
    public static function questions(int $categoryid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::TYPES, SQL_PARAMS_NAMED);
        return $DB->get_records_sql_menu("SELECT q.id, q.name
              FROM {question} q
              JOIN {question_versions} v ON v.questionid = q.id
              JOIN {question_bank_entries} e ON e.id = v.questionbankentryid
             WHERE e.questioncategoryid = :category AND q.qtype $insql AND q.parent = 0
                   AND v.version = (SELECT MAX(n.version) FROM {question_versions} n
                                     WHERE n.questionbankentryid = e.id AND n.status = 'ready')
          ORDER BY q.name, q.id", $params + ['category' => $categoryid], 0, self::LIMIT);
    }

    /**
     * Make a package of questions.
     *
     * @param int[] $ids
     * @param string $title
     * @param bool $slides Course Presentation instead of a Question Set.
     * @return array Path of the package and the names of questions that were left out.
     */
    public static function to_h5p(array $ids, string $title, bool $slides): array {
        $parts = [];
        $left = [];
        foreach (array_slice($ids, 0, self::LIMIT) as $id) {
            $question = \question_bank::load_question($id);
            question_require_capability_on($question, 'use');
            $part = self::convert($question);
            if ($part) {
                $parts[] = $part;
            } else {
                $left[] = $question->name;
            }
        }
        if (!$parts) {
            throw new \moodle_exception('error_noquestions', 'local_icpro');
        }
        $path = $slides ? package::build('H5P.CoursePresentation', h5p_factory::presentation($parts), $title)
            : package::build('H5P.QuestionSet', h5p_factory::question_set($parts), $title);
        return [$path, $left];
    }

    /**
     * One question as part of an H5P.
     *
     * @param \question_definition $question
     * @return \stdClass|null
     */
    private static function convert(\question_definition $question): ?\stdClass {
        $html = self::html($question->questiontext, (int) $question->questiontextformat);
        $plain = question::text($html);
        switch ($question->get_type_name()) {
            case 'multichoice':
                $single = $question instanceof \qtype_multichoice_single_question;
                $best = max(array_map(fn($answer) => (float) $answer->fraction, $question->answers));
                return h5p_factory::multichoice($html, array_values(array_map(fn($answer) => [
                    'text' => '<div>' . self::html($answer->answer, (int) $answer->answerformat) . '</div>',
                    'correct' => $single ? $best > 0 && (float) $answer->fraction === $best : (float) $answer->fraction > 0,
                    'feedback' => question::text($answer->feedback),
                ], $question->answers)), $single, $question->name);
            case 'truefalse':
                return h5p_factory::truefalse($html, (bool) $question->rightanswer, $question->name);
            case 'shortanswer':
            case 'numerical':
                $answers = array_filter($question->answers, fn($answer) => (float) $answer->fraction > 0.99999
                    && $answer->answer !== '*');
                $gap = self::gap($answers);
                return $gap === '' ? null : h5p_factory::blanks($plain, ["<p>*$gap*</p>"], $question->name);
            case 'gapselect':
            case 'ddwtos':
                return self::convert_gaps($question);
            case 'match':
                return self::convert_match($question, $plain);
            case 'essay':
                return h5p_factory::essay($html, $question->name);
            default:
                return null;
        }
    }

    /**
     * HTML of a question. Pictures of the question bank cannot be reached from a package, so they are left out.
     *
     * @param string $text
     * @param int $format
     * @return string
     */
    private static function html(string $text, int $format): string {
        $html = format_text($text, $format, ['noclean' => false, 'filter' => false, 'para' => false]);
        return trim(preg_replace('/<img\b[^>]*@@PLUGINFILE@@[^>]*>/i', '', $html));
    }

    /**
     * Answers as the text of a gap.
     *
     * The signs for alternatives, tips and the end of a gap cannot be written as text, so answers with them are left out.
     *
     * @param \question_answer[] $answers
     * @return string Empty when no answer is left.
     */
    private static function gap(array $answers): string {
        $texts = array_map(fn($answer) => trim((string) $answer->answer), $answers);
        return implode('/', array_map('s', array_filter($texts, fn($text) => $text !== '' && !preg_match('~[*/:]~', $text))));
    }

    /**
     * Text with gaps and words.
     *
     * @param \question_definition $question
     * @return \stdClass|null
     */
    private static function convert_gaps(\question_definition $question): ?\stdClass {
        $used = [];
        $text = question::text($question->questiontext);
        $text = preg_replace_callback('/\[\[(\d+)\]\]/', function (array $match) use ($question, &$used): string {
            foreach ($question->places as $place => $group) {
                $choice = $question->choices[$group][$question->rightchoices[$place]] ?? null;
                if ($choice && !isset($used[$place])) {
                    $used[$place] = str_replace(['*', ':'], ['', '-'], question::text($choice->text));
                    return '*' . $used[$place] . '*';
                }
            }
            return '';
        }, $text);
        $wrong = [];
        foreach ($question->choices as $choices) {
            foreach ($choices as $choice) {
                $word = str_replace(['*', ':'], ['', '-'], question::text($choice->text));
                if (!in_array($word, $used, true)) {
                    $wrong[] = '*' . $word . '*';
                }
            }
        }
        return $used ? h5p_factory::dragtext(get_string('dragwords', 'local_icpro'), $text, implode(' ', $wrong), $question->name)
            : null;
    }

    /**
     * Pairs as a text with words to drag.
     *
     * @param \question_definition $question
     * @param string $plain
     * @return \stdClass
     */
    private static function convert_match(\question_definition $question, string $plain): \stdClass {
        $lines = [];
        $used = [];
        foreach ($question->stems as $key => $stem) {
            $word = str_replace(['*', ':'], ['', '-'], question::text($question->choices[$question->right[$key]]));
            $used[$question->right[$key]] = true;
            $lines[] = str_replace('*', '', question::text($stem)) . ' *' . $word . '*';
        }
        $wrong = array_map(
            fn($choice) => '*' . str_replace(['*', ':'], ['', '-'], question::text($choice)) . '*',
            array_diff_key($question->choices, $used)
        );
        return h5p_factory::dragtext($plain, implode("\n", $lines), implode(' ', $wrong), $question->name);
    }

    /**
     * Moodle XML of the questions in a package.
     *
     * @param \stdClass $params
     * @param string $library
     * @return array XML, number of questions and names of content types that were left out.
     */
    public static function to_xml(\stdClass $params, string $library): array {
        $questions = [];
        $left = [];
        foreach (content_tree::nodes($params, $library) as $node) {
            $title = $node->title === '' ? str_replace('H5P.', '', $node->library) : $node->title;
            if ($node->library === 'H5P.SingleChoiceSet') {
                foreach (\local_icpro\live\question_source::find($node->params, $node->library) as $row) {
                    $options = array_map('s', $row['options']);
                    $questions[] = self::xml_choice($row['text'], s($row['text']), $options, $row['correct']);
                }
            } else if ($node->library === 'H5P.MultiChoice') {
                $answers = array_values((array) ($node->params->answers ?? []));
                $questions[] = self::xml_choice(
                    $title,
                    (string) ($node->params->question ?? ''),
                    array_map(fn($answer) => self::safe((string) ($answer->text ?? '')), $answers),
                    array_keys(array_filter($answers, fn($answer) => !empty($answer->correct)))
                );
            } else if ($node->library === 'H5P.TrueFalse') {
                $right = ($node->params->correct ?? 'true') === 'true';
                $questions[] = self::xml(
                    'truefalse',
                    $title,
                    (string) ($node->params->question ?? ''),
                    self::xml_answer($right ? 100 : 0, 'true', 'moodle_auto_format')
                    . self::xml_answer($right ? 0 : 100, 'false', 'moodle_auto_format')
                );
            } else if ($node->library === 'H5P.Blanks') {
                $task = (string) ($node->params->text ?? '')
                    . implode('', array_map('strval', (array) ($node->params->questions ?? [])));
                $questions[] = self::xml('cloze', $title, self::cloze($task, !empty($node->params->behaviour->caseSensitive)), '');
            } else if ($node->library === 'H5P.DragText' || $node->library === 'H5P.MarkTheWords') {
                $questions[] = self::xml_words($title, $node);
            } else if ($node->library === 'H5P.Essay') {
                $questions[] = self::xml(
                    'essay',
                    $title,
                    (string) ($node->params->taskDescription ?? ''),
                    '<responseformat>editor</responseformat><responserequired>1</responserequired>'
                    . '<responsefieldlines>10</responsefieldlines><attachments>0</attachments>'
                );
            } else if (!\local_icpro\shield\json_sanitizer::is_passive($node->library)) {
                $left[] = $title;
            }
        }
        $questions = array_filter($questions);
        return ['<?xml version="1.0" encoding="UTF-8"?><quiz>' . implode('', $questions) . '</quiz>', count($questions), $left];
    }

    /**
     * HTML of a package without scripts. H5P cleans it when it shows it, but the question bank does not.
     *
     * @param string $html
     * @return string
     */
    private static function safe(string $html): string {
        return $html === '' ? '' : clean_text($html, FORMAT_HTML);
    }

    /**
     * One question in Moodle XML.
     *
     * @param string $type
     * @param string $name
     * @param string $html
     * @param string $rest
     * @return string
     */
    private static function xml(string $type, string $name, string $html, string $rest): string {
        // The question bank cuts a name at "<", unless a blank follows.
        $name = \core_text::substr(preg_replace('/<(?=\S)/', '< ', question::text($name)), 0, 250);
        return "<question type=\"$type\"><name><text>" . self::cdata($name) . '</text></name><questiontext format="html"><text>'
            . self::cdata(self::safe($html)) . '</text></questiontext>' . $rest . '</question>';
    }

    /**
     * Text for XML.
     *
     * @param string $text
     * @return string
     */
    private static function cdata(string $text): string {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $text) . ']]>';
    }

    /**
     * Answer in Moodle XML.
     *
     * @param float $fraction Percent.
     * @param string $text
     * @param string $format
     * @return string
     */
    private static function xml_answer(float $fraction, string $text, string $format = 'html'): string {
        return "<answer fraction=\"" . round($fraction, 5) . "\" format=\"$format\"><text>"
            . self::cdata($text) . '</text></answer>';
    }

    /**
     * Multiple choice question in Moodle XML.
     *
     * @param string $name
     * @param string $html
     * @param string[] $options
     * @param int[] $correct
     * @return string|null
     */
    private static function xml_choice(string $name, string $html, array $options, array $correct): ?string {
        if (!$correct || count($options) < 2) {
            return null;
        }
        $answers = '';
        $wrong = count($options) - count($correct);
        foreach ($options as $index => $option) {
            // Wrong choices take away points, as H5P does it; else choosing everything would give full marks.
            $fraction = in_array($index, $correct, true) ? 100 / count($correct)
                : (count($correct) > 1 && $wrong ? -100 / count($correct) : 0);
            $answers .= self::xml_answer(max(-100, $fraction), $option);
        }
        return self::xml('multichoice', $name, $html, '<single>' . (count($correct) === 1 ? 'true' : 'false')
            . '</single><shuffleanswers>true</shuffleanswers><answernumbering>none</answernumbering>' . $answers);
    }

    /**
     * Text with gaps in the notation of the Cloze type.
     *
     * @param string $html
     * @param bool $case
     * @return string
     */
    private static function cloze(string $html, bool $case): string {
        return preg_replace_callback('/\*([^*]+)\*/', function (array $match) use ($case): string {
            $gap = preg_replace('/:.*$/s', '', html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $answers = array_map(fn($text) => '=' . preg_replace('/([}#~\\\\"])/', '\\\\$1', trim($text)), explode('/', $gap));
            return '{1:' . ($case ? 'SHORTANSWER_C' : 'SHORTANSWER') . ':' . s(implode('~', $answers)) . '}';
        }, $html);
    }

    /**
     * Text with words to choose, from the content types with asterisks.
     *
     * @param string $title
     * @param \stdClass $node
     * @return string|null
     */
    private static function xml_words(string $title, \stdClass $node): ?string {
        $words = [];
        $text = preg_replace_callback('/\*([^*]+)\*/', function (array $match) use (&$words): string {
            $words[] = question::text(preg_replace('/(?<!\\\\)[:\\\\].*$/s', '', $match[1]));
            return '[[' . count($words) . ']]';
        }, (string) ($node->params->textField ?? ''));
        if (!$words) {
            return null;
        }
        preg_match_all('/\*([^*]+)\*/', (string) ($node->params->distractors ?? ''), $wrong);
        $choices = '';
        foreach (array_merge($words, $wrong[1]) as $word) {
            $choices .= '<selectoption><text>' . self::cdata($word) . '</text><group>1</group></selectoption>';
        }
        $task = (string) ($node->params->taskDescription ?? '');
        return self::xml(
            'gapselect',
            $title,
            $task . '<p>' . nl2br($text, false) . '</p>',
            '<shuffleanswers>1</shuffleanswers>' . $choices
        );
    }

    /**
     * Put the questions of a package into a category of the question bank.
     *
     * @param \stored_file $file
     * @param int $categoryid
     * @param \stdClass $course
     * @return array Ids of the new questions and names of what was left out.
     */
    public static function to_question_bank(\stored_file $file, int $categoryid, \stdClass $course): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $content = package::read($file);
        // A question of the bank has fixed numbers, so formulas get those of the first variant.
        \local_icpro\shield\json_sanitizer::personalise($content->params, $content->library, (object) ['formulas' => 1], 1);
        [$xml, $count, $left] = self::to_xml($content->params, $content->library);
        if (!$count) {
            throw new \moodle_exception('error_noquestions', 'local_icpro');
        }
        $category = $DB->get_record('question_categories', ['id' => $categoryid], '*', MUST_EXIST);
        $context = \context::instance_by_id($category->contextid);
        require_capability('moodle/question:add', $context);
        $category->context = $context;
        $path = make_request_directory() . '/questions.xml';
        file_put_contents($path, $xml);
        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setContexts([$context]);
        $format->setCourse($course);
        $format->setFilename($path);
        $format->setRealfilename('questions.xml');
        $format->setMatchgrades('nearest');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        $format->set_display_progress(false);
        ob_start();
        $done = $format->importpreprocess() && $format->importprocess() && $format->importpostprocess();
        $output = ob_get_clean();
        if (!$done) {
            throw new \moodle_exception('error_import', 'local_icpro', '', question::text($output));
        }
        return [$format->questionids, $left];
    }

    /**
     * Create a hidden quiz with the questions of a package. They are stored in the question bank of the quiz itself.
     *
     * @param \stored_file $file
     * @param \stdClass $course
     * @param string $name
     * @return array Course module id, ids of the questions and names of what was left out.
     */
    public static function to_quiz(\stored_file $file, \stdClass $course, string $name): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        $cmid = self::create_quiz($course, $name);
        try {
            $context = \context_module::instance($cmid);
            // Before Moodle 5.0 the first function does not create the category.
            $category = question_get_default_category($context->id, true) ?: question_make_default_categories([$context]);
            [$ids, $left] = self::to_question_bank($file, (int) $category->id, $course);
        } catch (\moodle_exception $e) {
            // An empty quiz helps nobody.
            self::delete_activity($course, $cmid);
            throw $e;
        }
        $quiz = $DB->get_record('quiz', ['id' => get_coursemodule_from_id('quiz', $cmid)->instance], '*', MUST_EXIST);
        $quiz->cmid = $cmid;
        foreach ($ids as $id) {
            quiz_add_quiz_question($id, $quiz, 0);
        }
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        return [$cmid, $ids, $left];
    }

    /**
     * Delete an activity.
     *
     * @param \stdClass $course
     * @param int $cmid
     */
    private static function delete_activity(\stdClass $course, int $cmid): void {
        $actions = \core_courseformat\formatactions::cm($course);
        if (method_exists($actions, 'delete')) {
            // Moodle 5.2 and later.
            $actions->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }

    /**
     * Create a hidden quiz without questions.
     *
     * @param \stdClass $course
     * @param string $name
     * @return int Course module id.
     */
    private static function create_quiz(\stdClass $course, string $name): int {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $context = \context_course::instance($course->id);
        require_capability('moodle/course:manageactivities', $context);
        require_capability('mod/quiz:addinstance', $context);
        [$module, , , , $data] = prepare_new_moduleinfo_data($course, 'quiz', 0);
        $settings = (array) get_config('quiz');
        foreach ($settings as $key => $value) {
            if (is_scalar($value) && !str_ends_with($key, '_adv') && !str_ends_with($key, '_locked') && !isset($data->$key)) {
                $data->$key = $value;
            }
        }
        $data->name = \core_text::substr($name, 0, 250);
        $data->introeditor = ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0];
        $data->module = $module->id;
        // Learners see the quiz when the teacher has looked at it.
        $data->visible = 0;
        $data->quizpassword = '';
        $data->timeopen = $data->timeclose = 0;
        $data->grade = (float) ($settings['maximumgrade'] ?? 10);
        $data->sumgrades = 0;
        $data->cmidnumber = '';
        // The site stores the review options as bits, but the quiz expects the checkboxes of its form.
        $times = ['during' => 0x10000, 'immediately' => 0x01000, 'open' => 0x00100, 'closed' => 0x00010];
        foreach (self::REVIEW as $option) {
            foreach ($times as $time => $bit) {
                $data->{$option . $time} = (int) ((bool) ((int) ($settings['review' . $option] ?? 0) & $bit));
            }
        }
        return (int) add_moduleinfo($data, $course)->coursemodule;
    }
}
