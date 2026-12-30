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
 * Makes H5P drafts from learning material with a language model.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_builder {
    /** @var int Most questions and most cards. */
    public const MAXITEMS = 30;

    /**
     * Create drafts in the content bank of a course.
     *
     * @param \context $context
     * @param int $userid
     * @param string $title
     * @param string $material
     * @param int $questions Number of questions.
     * @param int $cards Number of cards.
     * @param string $language Name of the language of the result, or an empty text for that of the material.
     * @return \core_contentbank\content[]
     */
    public static function build(
        \context $context,
        int $userid,
        string $title,
        string $material,
        int $questions,
        int $cards,
        string $language
    ): array {
        $data = (new ai_client())->ask(self::task($questions, $cards, $language), $material);
        $made = [];
        $set = self::questions($data, $questions);
        if ($set) {
            $path = package::build('H5P.QuestionSet', h5p_factory::question_set($set), $title);
            $made[] = h5p_factory::to_content_bank($context, $path, $title, $userid, true);
        }
        $deck = self::cards($data, $cards);
        if ($deck) {
            $name = get_string('cardsof', 'local_icpro', $title);
            $path = package::build('H5P.Dialogcards', h5p_factory::dialogcards($deck, $title), $name);
            $made[] = h5p_factory::to_content_bank($context, $path, $name, $userid, true);
        }
        if (!$made) {
            throw new \moodle_exception('error_aianswer', 'local_icpro');
        }
        return $made;
    }

    /**
     * Task for the model.
     *
     * @param int $questions
     * @param int $cards
     * @param string $language
     * @return string
     */
    private static function task(int $questions, int $cards, string $language): string {
        $language = $language === '' ? 'the language of the material' : $language;
        return "You write exam questions for teachers. Use only facts from the material. Write in $language. "
            . "Return JSON with \"questions\" (exactly $questions items) and \"cards\" (exactly $cards items). "
            . 'Mix three types of questions: '
            . '{"type":"choice","question":"...","options":[{"text":"...","correct":true,"feedback":"..."}]} with 3 to 5 options, '
            . '{"type":"truefalse","question":"a statement","correct":false}, '
            . '{"type":"blank","sentence":"A sentence with one *missing word* between asterisks."}. '
            . 'A card is {"front":"question or term","back":"short answer"}. '
            . 'Wrong options must be plausible. Do not repeat a question.';
    }

    /**
     * Questions the answer holds. Those with mistakes in their form are left out.
     *
     * @param \stdClass $data
     * @param int $limit
     * @return \stdClass[]
     */
    public static function questions(\stdClass $data, int $limit): array {
        $set = [];
        foreach (is_array($data->questions ?? null) ? $data->questions : [] as $row) {
            $question = is_object($row) ? self::question($row) : null;
            if ($question && count($set) < $limit) {
                $set[] = $question;
            }
        }
        return $set;
    }

    /**
     * One question.
     *
     * @param \stdClass $row
     * @return \stdClass|null
     */
    private static function question(\stdClass $row): ?\stdClass {
        $text = self::text($row->question ?? $row->sentence ?? '');
        if ($text === '') {
            return null;
        }
        if (($row->type ?? '') === 'truefalse' && is_bool($row->correct ?? null)) {
            return h5p_factory::truefalse(h5p_factory::html($text), $row->correct, $text);
        }
        if (($row->type ?? '') === 'blank') {
            return preg_match('/\*[^*\n]+\*/', $text) && substr_count($text, '*') % 2 === 0
                ? h5p_factory::blanks(
                    get_string('fillin', 'local_icpro'),
                    [h5p_factory::html($text)],
                    str_replace('*', '', $text)
                ) : null;
        }
        $answers = [];
        foreach (is_array($row->options ?? null) ? $row->options : [] as $option) {
            $answer = self::text($option->text ?? '');
            if ($answer !== '') {
                $answers[] = ['text' => '<div>' . s($answer) . '</div>', 'correct' => ($option->correct ?? false) === true,
                    'feedback' => self::text($option->feedback ?? '')];
            }
        }
        $correct = count(array_filter($answers, fn($answer) => $answer['correct']));
        return count($answers) > 1 && $correct && $correct < count($answers)
            ? h5p_factory::multichoice(h5p_factory::html($text), $answers, $correct === 1, $text) : null;
    }

    /**
     * Cards the answer holds.
     *
     * @param \stdClass $data
     * @param int $limit
     * @return array[]
     */
    public static function cards(\stdClass $data, int $limit): array {
        $cards = [];
        foreach (is_array($data->cards ?? null) ? $data->cards : [] as $row) {
            $card = ['front' => self::text($row->front ?? ''), 'back' => self::text($row->back ?? '')];
            if ($card['front'] !== '' && $card['back'] !== '' && count($cards) < $limit) {
                $cards[] = $card;
            }
        }
        return $cards;
    }

    /**
     * Plain text of limited length.
     *
     * @param mixed $value
     * @return string
     */
    private static function text($value): string {
        return is_scalar($value) ? \core_text::substr(trim((string) $value), 0, 1000) : '';
    }

    /**
     * Jobs a person has started today, to keep the costs of the service in view.
     *
     * @param int $userid
     * @return int
     */
    public static function used_today(int $userid): int {
        $used = explode('/', (string) get_user_preferences('local_icpro_aijobs', '', $userid));
        return $used[0] === date('Ymd') ? (int) ($used[1] ?? 0) : 0;
    }

    /**
     * Count a job of the current person.
     */
    public static function count_job(): void {
        global $USER;
        $used = self::used_today($USER->id);
        $limit = (int) get_config('local_icpro', 'aidaily');
        if ($limit && $used >= $limit) {
            throw new \moodle_exception('error_ailimit', 'local_icpro', '', $limit);
        }
        set_user_preference('local_icpro_aijobs', date('Ymd') . '/' . ($used + 1));
    }

    /**
     * Put a job into the queue.
     *
     * @param \context $context
     * @param \stdClass $data With title, material, questions, cards and language.
     */
    public static function queue(\context $context, \stdClass $data): void {
        global $USER;
        self::count_job();
        $task = new \local_icpro\task\build_content();
        $task->set_userid($USER->id);
        $task->set_custom_data(['contextid' => $context->id] + (array) $data);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Jobs of the current person that are not done yet.
     *
     * @return int
     */
    public static function waiting(): int {
        global $DB, $USER;
        return $DB->count_records('task_adhoc', ['component' => 'local_icpro', 'userid' => $USER->id,
            'classname' => '\\' . \local_icpro\task\build_content::class]);
    }
}
