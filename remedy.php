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
 * Material that learners see after a wrong answer.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use local_icpro\local\navigation;
use local_icpro\local\pool;
use local_icpro\local\remediation;

require_login();
$id = required_param('id', PARAM_INT);
$entry = optional_param('entry', -1, PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$cm = navigation::module_page($id, 'remedy');
$base = new moodle_url('/local/icpro/remedy.php', ['id' => $cm->id]);
if ($delete) {
    require_sesskey();
    remediation::delete($cm->id, $delete);
    redirect($base);
}
$rows = array_column(remediation::all($cm->id), null, 'id');
$parts = remediation::parts($cm->id);
if ($entry >= 0) {
    $items = pool::available_items($cm->context, $cm->id);
    $old = $rows[$entry] ?? null;
    if ($old && $old->contentid) {
        $items += [$old->contentid => get_string('remedy_current', 'local_icpro')];
    }
    $form = new \local_icpro\form\remedy($base, ['parts' => $parts, 'items' => $items]);
    $form->set_data(['id' => $cm->id, 'entry' => $old ? $entry : 0]
        + ($old ? ['title' => $old->title, 'subcontent' => $old->subcontent,
        'minpercent' => (int) round(100 * $old->minscaled), 'contentid' => $old->contentid,
        'content' => ['text' => $old->content, 'format' => $old->contentformat]] : []));
    if ($form->is_cancelled()) {
        redirect($base);
    }
    if ($data = $form->get_data()) {
        $data->id = $data->entry;
        $data->contentformat = $data->content['format'];
        $data->content = $data->content['text'];
        remediation::save($cm, $data);
        redirect($base, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header(), navigation::render_tabs('remedy');
    $form->display();
    echo $OUTPUT->footer();
    exit;
}
$list = [];
foreach ($rows as $row) {
    $list[] = [
        'title' => format_string($row->title, true, ['context' => $cm->context, 'escape' => false]),
        'part' => $parts[(string) $row->subcontent] ?? get_string('remedy_gone', 'local_icpro'),
        'percent' => (int) round(100 * $row->minscaled),
        'editurl' => (new moodle_url($base, ['entry' => $row->id]))->out(false),
        'deleteurl' => (new moodle_url($base, ['delete' => $row->id, 'sesskey' => sesskey()]))->out(false),
    ];
}
echo $OUTPUT->header(), navigation::render_tabs('remedy');
echo $OUTPUT->render_from_template('local_icpro/remedy', ['rows' => $list, 'hasrows' => (bool) $list,
    'active' => (bool) \local_icpro\local\config::get($cm->id)->remediate,
        'addurl' => (new moodle_url($base, ['entry' => 0]))->out(false)]);
echo $OUTPUT->footer();
