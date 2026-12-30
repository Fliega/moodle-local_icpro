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
 * Grades for essays, recordings and documentation tools.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\gradebook\recordings;
use local_icpro\gradebook\rubric;
use local_icpro\gradebook\rubric_grader;
use local_icpro\local\config;
use local_icpro\local\navigation;
use local_icpro\local\text;

require_login();
$id = required_param('id', PARAM_INT);
$graded = optional_param('graded', 0, PARAM_BOOL);
$answerid = optional_param('answer', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$cm = navigation::module_page($id, 'grade', ['graded' => (int) $graded]);
$base = new moodle_url('/local/icpro/grade.php', ['id' => $cm->id, 'graded' => (int) $graded]);
$here = new moodle_url($base, ['page' => $page]);
$rubric = rubric::from_json(config::get($cm->id)->rubric);

if (data_submitted()) {
    require_sesskey();
    if (optional_param('saverubric', 0, PARAM_BOOL)) {
        require_capability('local/icpro:configure', $cm->context);
        $new = rubric::from_text(text::plain(optional_param('rubric', '', PARAM_RAW), 50000));
        config::save($cm->id, ['rubric' => $new->to_json()]);
        redirect($base, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $before = array_keys(rubric_grader::answers($cm, $graded, $page));
    $levels = optional_param_array('level', [], PARAM_INT);
    $percent = optional_param('percent', '', PARAM_RAW_TRIMMED);
    rubric_grader::grade(
        $cm,
        $answerid,
        $levels,
        is_numeric($percent) ? (int) $percent : null,
        text::plain(optional_param('feedback', '', PARAM_RAW), 10000)
    );
    // The next one that waits, or the first one after the last.
    $position = (int) array_search($answerid, $before);
    $next = $before[$position + 1] ?? $before[0] ?? 0;
    redirect(
        new moodle_url($here, $next && $next != $answerid ? ['answer' => $next] : []),
        get_string('gradesaved', 'local_icpro'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$count = rubric_grader::count_answers($cm, $graded);
$page = min($page, max(0, (int) ceil($count / rubric_grader::PERPAGE) - 1));
$answers = rubric_grader::answers($cm, $graded, $page);
$answer = $answers[$answerid] ?? (reset($answers) ?: null);
$list = [];
foreach ($answers as $row) {
    $list[] = ['name' => fullname($row), 'date' => userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        'url' => (new moodle_url($here, ['answer' => $row->id]))->out(false), 'active' => $answer && $row->id === $answer->id];
}
$data = [
    'action' => $here->out(false),
    'sesskey' => sesskey(),
    'graded' => $graded,
    'waitingurl' => (new moodle_url($base, ['graded' => 0]))->out(false),
    'gradedurl' => (new moodle_url($base, ['graded' => 1]))->out(false),
    'answers' => $list,
    'paging' => $OUTPUT->paging_bar($count, $page, rubric_grader::PERPAGE, $base),
    'hasanswers' => (bool) $list,
    'canedit' => has_capability('local/icpro:configure', $cm->context),
    'rubric' => $rubric->to_text(),
    'active' => (bool) config::get($cm->id)->manual,
];
if ($answer) {
    $chosen = json_decode((string) $answer->rubricdata, true) ?: [];
    $criteria = [];
    foreach ($rubric->criteria() as $number => $criterion) {
        $levels = [];
        foreach ($criterion['levels'] as $level => $row) {
            $levels[] = $row + ['value' => $level, 'number' => $number,
                'checked' => $answer->timegraded && ($chosen[$number] ?? null) === $level];
        }
        $criteria[] = ['name' => $criterion['name'], 'levels' => $levels];
    }
    $data['answer'] = [
        'id' => $answer->id,
        'name' => fullname($answer),
        'prompt' => (string) $answer->prompt,
        'response' => (string) $answer->response,
        'recording' => recordings::url($cm->context, (int) $answer->id),
        'criteria' => $criteria,
        'hascriteria' => (bool) $criteria,
        'percent' => $answer->timegraded ? (int) round(100 * $answer->scaled) : '',
        'feedback' => (string) $answer->feedback,
    ];
}
echo $OUTPUT->header(), navigation::render_tabs('grade');
groups_print_activity_menu($cm, $base);
echo $OUTPUT->render_from_template('local_icpro/grade', $data);
echo $OUTPUT->footer();
