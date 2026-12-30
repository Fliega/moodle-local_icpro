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

use local_icpro\shield\json_sanitizer;
use local_icpro\shield\server_grader;

/**
 * Takes the answers of the player and turns them into an attempt of the H5P activity.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submission_service {
    /** @var int Largest request, in bytes. */
    public const MAXSIZE = 1048576;

    /** @var int Most statements of one item. */
    private const MAXSTATEMENTS = 500;

    /**
     * Constructor.
     *
     * @param \cm_info $cm
     * @param \stdClass $config
     */
    public function __construct(
        /** @var \cm_info Activity. */
        private \cm_info $cm,
        /** @var \stdClass Its settings. */
        private \stdClass $config
    ) {
    }

    /**
     * Hand in.
     *
     * @param string $token Token of the session.
     * @param string $submissionid Chosen by the browser; the same id is taken only once.
     * @param \stdClass $statements Lists of xAPI statements by number of the item.
     * @param int $duration Seconds the learner worked.
     * @return \stdClass Answer for the player: status (stored, hidden or preview), raw, max, scaled, left, waiting.
     */
    public function submit(string $token, string $submissionid, \stdClass $statements, int $duration): \stdClass {
        global $USER;
        $lock = session::lock($this->cm->id, $USER->id);
        try {
            $row = session::by_token($this->cm->id, $token);
            $known = session::receipt($row, $submissionid);
            if ($known) {
                return $known;
            }
            $single = config::single_submission($this->config);
            if ($row->state !== session::OPEN && ($single || $row->state === session::DONE)) {
                throw new \moodle_exception('error_submitted', 'local_icpro');
            }
            $left = session::attempts_left($this->config, $this->cm->instance, $USER->id);
            if ($left === 0) {
                throw new \moodle_exception('error_noattempts', 'local_icpro');
            }
            $result = $this->mark($row, $statements);
            $duration = $this->plausible_duration($row, $duration);
            $attemptid = $this->store($result, $duration);
            $answer = (object) [
                'status' => $attemptid ? 'stored' : 'preview',
                'raw' => $result['raw'],
                'max' => $result['max'],
                'scaled' => $result['max'] ? round($result['raw'] / $result['max'], 4) : 0,
                'left' => $left === null ? -1 : max(0, $left - (int) ($attemptid > 0)),
                'waiting' => $attemptid && $this->config->manual ? result_listener::count_open($result['items']) : 0,
            ];
            if ($attemptid && $this->config->shield && self::is_grade_hidden($this->cm, (int) $USER->id)) {
                $answer = (object) (['status' => 'hidden', 'raw' => 0, 'max' => 0, 'scaled' => 0] + (array) $answer);
            }
            session::submitted($row, $submissionid, $answer, $this->summary($result), $attemptid, $single);
        } finally {
            $lock->release();
        }
        if ($attemptid) {
            result_listener::handle($this->cm, $USER->id, $this->config, $row, $result, $attemptid);
        }
        return $answer;
    }

    /**
     * The browser reports the time, but it cannot be longer than the session.
     *
     * @param \stdClass $row
     * @param int $duration
     * @return int
     */
    private function plausible_duration(\stdClass $row, int $duration): int {
        return max(0, min($duration, time() - $row->timecreated));
    }

    /**
     * Mark all items.
     *
     * @param \stdClass $row Session.
     * @param \stdClass $statements
     * @return array With raw, max, items, and passed (statements that go to the activity as they are) or null.
     */
    private function mark(\stdClass $row, \stdClass $statements): array {
        $total = ['raw' => 0, 'max' => 0, 'items' => [], 'passed' => null];
        $sum = 0;
        foreach ($row->items as $number => $item) {
            $list = $statements->$number ?? [];
            if (!is_array($list) || count($list) > self::MAXSTATEMENTS) {
                throw new \invalid_parameter_exception('statements');
            }
            $list = array_values(array_filter($list, 'is_object'));
            $content = session::content($this->config, $row, $number);
            if ($this->is_marked_here($content)) {
                $result = server_grader::grade($content->params, $content->library, $list);
            } else {
                $result = $this->mark_by_browser($list);
                self::describe($result['items'], $content);
                $total['passed'] = $list;
            }
            $total['raw'] += $result['raw'];
            $total['max'] += $result['max'];
            $sum += $result['max'] ? $result['raw'] / $result['max'] : 0;
            foreach ($result['items'] as $question) {
                if ($this->config->poolmode) {
                    $question->id = self::pool_id($number, $question->id);
                    $question->number = $number;
                }
                $total['items'][] = $question;
            }
        }
        if ($this->config->poolmode) {
            // Every item counts the same, whatever number of points its author gave.
            $total['raw'] = (int) round(100 * $sum / count($row->items));
            $total['max'] = 100;
            $total['passed'] = null;
        }
        return $total;
    }

    /**
     * Whether the server knows the answers of all questions.
     *
     * @param \stdClass $content
     * @return bool
     */
    private function is_marked_here(\stdClass $content): bool {
        return $this->config->shield || (($this->config->formulas || $this->config->poolmode || $this->config->manual)
            && !json_sanitizer::unsupported($content->params, $content->library));
    }

    /**
     * Id of a question of a pool. Two items may hold copies of the same question.
     *
     * @param int $number
     * @param string $id
     * @return string
     */
    public static function pool_id(int $number, string $id): string {
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(md5($number . '/' . $id), 4));
    }

    /**
     * Result as the content type itself has marked it.
     *
     * @param \stdClass[] $statements
     * @return array
     */
    private function mark_by_browser(array $statements): array {
        $result = ['raw' => 0, 'max' => 0, 'items' => []];
        foreach ($statements as $index => $statement) {
            $score = $statement->result->score ?? null;
            $max = max(0, min(100000, (int) ($score->max ?? 0)));
            $raw = max(0, min($max, (int) ($score->raw ?? 0)));
            $id = server_grader::subcontent((string) ($statement->object->id ?? ''));
            if (!$index) {
                [$result['raw'], $result['max']] = [$raw, $max];
            }
            if ($index || count($statements) === 1) {
                $description = (array) ($statement->object->definition->description ?? []);
                $response = $statement->result->response ?? '';
                $result['items'][] = (object) [
                    'id' => $id, 'title' => '', 'library' => '', 'question' => null,
                    'prompt' => \local_icpro\shield\type\question::text(reset($description)),
                    'response' => is_scalar($response) ? (string) $response : '',
                    'raw' => $raw, 'max' => $max,
                ];
            }
        }
        return $result;
    }

    /**
     * Add to results of a browser which questions they belong to.
     *
     * @param \stdClass[] $items
     * @param \stdClass $content With library and params.
     */
    public static function describe(array $items, \stdClass $content): void {
        $nodes = array_column(\local_icpro\shield\content_tree::nodes($content->params, $content->library), null, 'id');
        foreach ($items as $item) {
            $node = $nodes[$item->id] ?? null;
            if ($node) {
                $item->library = $node->library;
                $item->title = $node->title;
                $item->question = \local_icpro\shield\type\question::create($node->library, $node->params);
                $item->prompt = $item->question ? $item->question->prompt() : $item->prompt;
            }
        }
    }

    /**
     * Whether a learner may not see grades of this activity yet.
     *
     * @param \cm_info $cm
     * @param int $userid
     * @return bool
     */
    public static function is_grade_hidden(\cm_info $cm, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch(['courseid' => $cm->course, 'itemtype' => 'mod', 'itemmodule' => 'h5pactivity',
            'iteminstance' => $cm->instance, 'itemnumber' => 0]);
        if (!$item) {
            return false;
        }
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]);
        return $item->is_hidden() || ($grade && $grade->is_hidden());
    }

    /**
     * Store the attempt in the H5P activity, with its own checks for tracking and permission.
     *
     * @param array $result
     * @param int $duration
     * @return int Id of the attempt, 0 for a preview.
     */
    private function store(array $result, int $duration): int {
        global $DB, $USER;
        $manager = \mod_h5pactivity\local\manager::create_from_coursemodule($this->cm);
        if (!$manager->is_tracking_enabled() || !$manager->can_submit()) {
            return 0;
        }
        $agent = json_decode(json_encode(\core_xapi\local\statement\item_agent::create_from_user($USER)));
        $list = $result['passed'];
        if ($list === null) {
            $list = server_grader::statements(
                $result,
                $this->cm->context->id,
                $agent,
                $duration,
                $this->cm->get_name(),
                (bool) ($this->config->reveal || !$this->config->shield)
            );
        } else {
            $list = $this->own_statements($list, $agent);
        }
        if (!$list) {
            return 0;
        }
        $statements = array_map(fn($data) => \core_xapi\local\statement::create_from_data($data), $list);
        $done = \core_xapi\handler::create('mod_h5pactivity')->process_statements($statements);
        if (!reset($done)) {
            throw new \moodle_exception('error_store', 'local_icpro');
        }
        return (int) $DB->get_field_sql(
            'SELECT MAX(id) FROM {h5pactivity_attempts} WHERE h5pactivityid = ? AND userid = ?',
            [$this->cm->instance, $USER->id]
        );
    }

    /**
     * Statements of the browser with the person and the activity of this request, whatever they said themselves.
     *
     * @param \stdClass[] $list
     * @param \stdClass $agent
     * @return \stdClass[]
     */
    private function own_statements(array $list, \stdClass $agent): array {
        $own = [];
        foreach ($list as $index => $statement) {
            if (!isset($statement->result, $statement->verb, $statement->object) || !is_object($statement->object)) {
                continue;
            }
            $id = $index ? server_grader::subcontent((string) ($statement->object->id ?? '')) : '';
            if ($index && $id === '') {
                continue;
            }
            $statement->actor = $agent;
            $statement->object->id = \core_xapi\iri::generate(
                $this->cm->context->id . ($id === '' ? '' : '?subContentId=' . $id),
                'activity'
            );
            unset($statement->context->contextActivities->parent);
            $own[] = $statement;
        }
        return $own;
    }

    /**
     * Marks by question, as they are kept with the session.
     *
     * @param array $result
     * @return array
     */
    private function summary(array $result): array {
        return array_map(fn($item) => [
            'id' => $item->id, 'number' => $item->number ?? 0, 'library' => $item->library, 'prompt' => $item->prompt,
            'response' => \core_text::substr($item->response, 0, 20000),
            'readable' => $item->question ? $item->question->readable($item->response) : $item->response,
            'solutions' => $item->question ? $item->question->solutions() : [],
            'raw' => $item->raw, 'max' => $item->max,
        ], $result['items']);
    }
}
