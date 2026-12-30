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
 * Backup of Interactive Content Pro.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds settings and results to the backup of an activity.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_icpro_plugin extends backup_local_plugin {
    /** @var array[] Tables with settings and their fields. */
    private const SETTINGS = [
        'config' => ['shield', 'formulas', 'reveal', 'lockdown', 'sebkeys', 'offline', 'telemetry', 'embedded', 'embeddedmax',
            'poolmode', 'poolcontextid', 'poolcount', 'maxattempts', 'remediate', 'retrymode', 'solutionmode', 'brand', 'manual',
            'rubric'],
        'pool' => ['contentid'],
        'remedy' => ['subcontent', 'title', 'content', 'contentformat', 'contentid', 'minscaled', 'timemodified'],
        'blueprint' => ['contentid', 'contenthash', 'autosync', 'regrade', 'status', 'timecreated', 'timesynced'],
    ];

    /** @var array[] Tables with results and their fields. */
    private const RESULTS = [
        'session' => ['userid', 'seed', 'items', 'state', 'attemptid', 'clientstate', 'result', 'sebverified', 'timecreated',
            'timemodified', 'timesubmitted'],
        'telemetry' => ['userid', 'sessionid', 'subcontent', 'verb', 'mediatime', 'response', 'rawscore', 'maxscore',
            'timecreated'],
        'integrity' => ['userid', 'sessionid', 'eventtype', 'severity', 'duration', 'timecreated'],
        'progress' => ['userid', 'subcontent', 'scaled', 'watched', 'timemodified'],
        'submission' => ['userid', 'sessionid', 'attemptid', 'subcontent', 'library', 'prompt', 'response', 'timecreated',
            'graderid', 'rubricdata', 'feedback', 'scaled', 'timegraded'],
    ];

    /**
     * Structure for one activity.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        foreach (self::SETTINGS as $table => $fields) {
            $this->add_table($wrapper, $table, $fields);
        }
        if ($this->task->get_setting_value('userinfo')) {
            foreach (self::RESULTS as $table => $fields) {
                $element = $this->add_table($wrapper, $table, $fields);
                $element->annotate_ids('user', 'userid');
                if ($table === 'submission') {
                    $element->annotate_ids('user', 'graderid');
                    $element->annotate_files('local_icpro', 'recording', 'id');
                }
            }
            // The key of an embedded H5P is different in every course, so the name of the file goes with it.
            $list = new backup_nested_element('embeddeds');
            $element = new backup_nested_element(
                'embedded',
                ['id'],
                ['userid', 'filename', 'rawscore', 'maxscore', 'scaled', 'timemodified']
            );
            $wrapper->add_child($list);
            $list->add_child($element);
            $element->set_source_sql('SELECT e.*, f.filename FROM {local_icpro_embedded} e
                JOIN {files} f ON f.pathnamehash = e.itemkey WHERE e.cmid = ?', [backup::VAR_MODID]);
            $element->annotate_ids('user', 'userid');
        }
        return $plugin;
    }

    /**
     * Add one table.
     *
     * @param backup_nested_element $wrapper
     * @param string $table
     * @param string[] $fields
     * @return backup_nested_element
     */
    private function add_table(backup_nested_element $wrapper, string $table, array $fields): backup_nested_element {
        $list = new backup_nested_element($table . 's');
        $element = new backup_nested_element($table, ['id'], $fields);
        $wrapper->add_child($list);
        $list->add_child($element);
        $element->set_source_table('local_icpro_' . $table, ['cmid' => backup::VAR_MODID], 'id ASC');
        return $element;
    }
}
