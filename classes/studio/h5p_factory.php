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

/**
 * Builds parameters of H5P content types from plain data.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5p_factory {
    /**
     * Id for a part of an H5P.
     *
     * @return string
     */
    public static function uuid(): string {
        return \core\uuid::generate();
    }

    /**
     * Paragraph with plain text.
     *
     * @param string $text
     * @return string
     */
    public static function html(string $text): string {
        return '<p>' . nl2br(s(trim($text)), false) . '</p>';
    }

    /**
     * A part with its own library.
     *
     * @param string $library
     * @param array $params
     * @param string $title
     * @return \stdClass
     */
    public static function part(string $library, array $params, string $title): \stdClass {
        $title = shorten_text($title, 80);
        return (object) [
            'library' => package::versioned($library),
            'params' => json_decode(json_encode($params)),
            'subContentId' => self::uuid(),
            'metadata' => (object) ['contentType' => str_replace('H5P.', '', $library), 'license' => 'U', 'title' => $title,
                'extraTitle' => $title],
        ];
    }

    /**
     * Multiple choice question.
     *
     * @param string $question HTML.
     * @param array[] $answers Each with text (HTML), correct and feedback (plain text).
     * @param bool $single
     * @param string $title
     * @return \stdClass
     */
    public static function multichoice(string $question, array $answers, bool $single, string $title): \stdClass {
        return self::part('H5P.MultiChoice', [
            'question' => $question,
            'answers' => array_map(fn($answer) => [
                'text' => $answer['text'],
                'correct' => (bool) $answer['correct'],
                'tipsAndFeedback' => ['tip' => '', 'chosenFeedback' => ($answer['feedback'] ?? '') === '' ? ''
                    : '<div>' . s($answer['feedback']) . '</div>', 'notChosenFeedback' => ''],
            ], $answers),
            'behaviour' => ['enableRetry' => true, 'enableSolutionsButton' => true, 'enableCheckButton' => true,
                'type' => $single ? 'single' : 'multi', 'singlePoint' => false, 'randomAnswers' => true,
                'showSolutionsRequiresInput' => true, 'passPercentage' => 100],
            'overallFeedback' => [['from' => 0, 'to' => 100]],
        ], $title);
    }

    /**
     * True or false question.
     *
     * @param string $question HTML.
     * @param bool $correct
     * @param string $title
     * @return \stdClass
     */
    public static function truefalse(string $question, bool $correct, string $title): \stdClass {
        return self::part('H5P.TrueFalse', [
            'question' => $question,
            'correct' => $correct ? 'true' : 'false',
            'behaviour' => ['enableRetry' => true, 'enableSolutionsButton' => true, 'enableCheckButton' => true],
            'l10n' => ['trueText' => get_string('true', 'local_icpro'), 'falseText' => get_string('false', 'local_icpro')],
        ], $title);
    }

    /**
     * Text with gaps to fill in.
     *
     * @param string $task Plain text.
     * @param string[] $texts HTML with answers between asterisks.
     * @param string $title
     * @return \stdClass
     */
    public static function blanks(string $task, array $texts, string $title): \stdClass {
        return self::part('H5P.Blanks', [
            'text' => self::html($task),
            'questions' => $texts,
            'behaviour' => ['enableRetry' => true, 'enableSolutionsButton' => true, 'enableCheckButton' => true,
                'caseSensitive' => false, 'showSolutionsRequiresInput' => true, 'separateLines' => false,
                'acceptSpellingErrors' => false],
            'overallFeedback' => [['from' => 0, 'to' => 100]],
        ], $title);
    }

    /**
     * Text with words to drag.
     *
     * @param string $task Plain text.
     * @param string $text Plain text with answers between asterisks.
     * @param string $distractors Wrong words between asterisks.
     * @param string $title
     * @return \stdClass
     */
    public static function dragtext(string $task, string $text, string $distractors, string $title): \stdClass {
        return self::part('H5P.DragText', [
            'taskDescription' => self::html($task),
            'textField' => $text,
            'distractors' => $distractors,
            'behaviour' => ['enableRetry' => true, 'enableSolutionsButton' => true, 'enableCheckButton' => true,
                'instantFeedback' => false],
            'overallFeedback' => [['from' => 0, 'to' => 100]],
        ], $title);
    }

    /**
     * Open question.
     *
     * @param string $task HTML.
     * @param string $title
     * @return \stdClass
     */
    public static function essay(string $task, string $title): \stdClass {
        return self::part('H5P.Essay', [
            'taskDescription' => $task,
            'keywords' => [],
            'behaviour' => ['inputFieldSize' => '10', 'enableRetry' => false, 'ignoreScoring' => true, 'pointsHost' => 1],
            'overallFeedback' => [['from' => 0, 'to' => 100]],
        ], $title);
    }

    /**
     * Set of questions.
     *
     * @param \stdClass[] $questions
     * @return \stdClass
     */
    public static function question_set(array $questions): \stdClass {
        return json_decode(json_encode([
            'introPage' => ['showIntroPage' => false],
            'progressType' => 'dots',
            'passPercentage' => 50,
            'questions' => array_values($questions),
            'disableBackwardsNavigation' => false,
            'randomQuestions' => false,
            'endGame' => ['showResultPage' => true, 'showSolutionButton' => true, 'showRetryButton' => true,
                'overallFeedback' => [['from' => 0, 'to' => 100]], 'showAnimations' => false, 'skippable' => false],
            'override' => ['checkButton' => true],
        ]));
    }

    /**
     * Slides with one question each.
     *
     * @param \stdClass[] $questions
     * @return \stdClass
     */
    public static function presentation(array $questions): \stdClass {
        return json_decode(json_encode([
            'presentation' => [
                'slides' => array_map(fn($question) => [
                    'elements' => [['x' => 5, 'y' => 5, 'width' => 90, 'height' => 85, 'action' => $question,
                        'alwaysDisplayComments' => false, 'backgroundOpacity' => 0, 'displayAsButton' => false,
                        'buttonSize' => 'big', 'goToSlideType' => 'specified', 'invisible' => false, 'solution' => '']],
                    'keywords' => [['main' => $question->metadata->title]],
                    'slideBackgroundSelector' => new \stdClass(),
                ], array_values($questions)),
                'keywordListEnabled' => true,
                'keywordListAlwaysShow' => false,
                'keywordListAutoHide' => false,
                'keywordListOpacity' => 90,
                'globalBackgroundSelector' => new \stdClass(),
            ],
            'override' => ['activeSurface' => false, 'hideSummarySlide' => false, 'summarySlideSolutionButton' => true,
                'summarySlideRetryButton' => true, 'enablePrintButton' => false, 'social' => new \stdClass()],
        ]));
    }

    /**
     * Cards to turn over.
     *
     * @param array[] $cards Each with front and back as plain text.
     * @param string $title
     * @return \stdClass
     */
    public static function dialogcards(array $cards, string $title): \stdClass {
        return json_decode(json_encode([
            'title' => self::html($title),
            'mode' => 'normal',
            'description' => '',
            'dialogs' => array_map(fn($card) => ['text' => self::html($card['front']), 'answer' => self::html($card['back']),
                'tips' => new \stdClass()], $cards),
            'behaviour' => ['enableRetry' => true, 'disableBackwardsNavigation' => false, 'scaleTextNotCard' => false,
                'randomCards' => false, 'maxProficiency' => 5, 'quickProgression' => false],
        ]));
    }

    /**
     * Put a package into a content bank.
     *
     * @param \context $context
     * @param string $path
     * @param string $name
     * @param int $userid
     * @param bool $hidden Whether only the author sees it.
     * @return \core_contentbank\content
     */
    public static function to_content_bank(
        \context $context,
        string $path,
        string $name,
        int $userid,
        bool $hidden = false
    ): \core_contentbank\content {
        $name = \core_text::substr(trim($name) === '' ? 'H5P' : trim($name), 0, 200);
        $file = get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($userid)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => clean_filename($name) . '.h5p',
            'userid' => $userid,
        ], $path);
        $type = new \contenttype_h5p\contenttype($context);
        $content = $type->create_content((object) [
            'name' => $name,
            'usercreated' => $userid,
            'visibility' => $hidden ? \core_contentbank\content::VISIBILITY_UNLISTED : \core_contentbank\content::VISIBILITY_PUBLIC,
        ]);
        $content->import_file($file);
        $content->set_name($name);
        $file->delete();
        return $content;
    }
}
