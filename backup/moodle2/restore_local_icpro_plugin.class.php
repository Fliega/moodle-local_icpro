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
 * Restore of Interactive Content Pro.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Takes settings and results from the backup of an activity. Nothing in the file is trusted.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_icpro_plugin extends restore_local_plugin {
    /** @var string[] Tables that are read row by row. */
    private const TABLES = ['config', 'pool', 'remedy', 'blueprint', 'session', 'telemetry', 'integrity', 'progress', 'submission',
        'embedded'];

    /** @var array[] Rows that wait until the rest of the course is there. */
    private array $waiting = [];

    /**
     * Paths for one activity.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        $paths = [];
        foreach (self::TABLES as $table) {
            $paths[] = new restore_path_element('local_icpro_' . $table, $this->get_pathfor("/{$table}s/$table"));
        }
        return $paths;
    }

    /**
     * Settings.
     *
     * @param array $data
     */
    public function process_local_icpro_config($data) {
        $data = (array) $data;
        // Numbers of content banks mean nothing on another site.
        $this->waiting['bank'] = $this->task->is_samesite() ? (int) ($data['poolcontextid'] ?? 0) : 0;
        $data['poolcontextid'] = $this->waiting['bank'];
        \local_icpro\local\config::save($this->task->get_moduleid(), $data);
    }

    /**
     * Item of a pool. Items of the course get their new number at the end.
     *
     * @param array $data
     */
    public function process_local_icpro_pool($data) {
        $this->waiting['pool'][] = (int) ($data['contentid'] ?? 0);
    }

    /**
     * Remedial material.
     *
     * @param array $data
     */
    public function process_local_icpro_remedy($data) {
        global $DB;
        $data = (object) $data;
        $subcontent = clean_param((string) ($data->subcontent ?? ''), PARAM_ALPHANUMEXT);
        $id = $DB->insert_record('local_icpro_remedy', (object) [
            'cmid' => $this->task->get_moduleid(),
            'subcontent' => $subcontent === '' ? null : core_text::substr($subcontent, 0, 64),
            'title' => core_text::substr(clean_param((string) $data->title, PARAM_TEXT), 0, 255),
            'content' => $data->content,
            'contentformat' => (int) $data->contentformat,
            'contentid' => 0,
            'minscaled' => min(1, max(0, (float) $data->minscaled)),
            'timemodified' => (int) $data->timemodified,
        ]);
        if (!empty($data->contentid)) {
            $this->waiting['remedy'][$id] = (int) $data->contentid;
        }
    }

    /**
     * Link to a master.
     *
     * @param array $data
     */
    public function process_local_icpro_blueprint($data) {
        $this->waiting['blueprint'] = (object) $data;
    }

    /**
     * Session of a learner.
     *
     * @param array $data
     */
    public function process_local_icpro_session($data) {
        global $DB;
        $row = $this->own_row((object) $data);
        if (!$row) {
            return;
        }
        $old = $row->id;
        unset($row->id);
        $row->seed = max(1, (int) $row->seed);
        // An attempt goes on only where it began.
        $row->state = (int) $row->state === \local_icpro\local\session::OPEN
            ? \local_icpro\local\session::REPLACED : (int) $row->state;
        $row->token = random_string(32);
        $row->locked = 0;
        $row->attemptid = (int) $row->attemptid;
        $id = $DB->insert_record('local_icpro_session', $row);
        $this->set_mapping('local_icpro_session', $old, $id);
        $this->waiting['session'][$id] = $row->attemptid;
    }

    /**
     * Event of the player.
     *
     * @param array $data
     */
    public function process_local_icpro_telemetry($data) {
        $this->insert_event('local_icpro_telemetry', (object) $data, 'verb', \local_icpro\analytics\telemetry::VERBS);
    }

    /**
     * Event of the integrity log.
     *
     * @param array $data
     */
    public function process_local_icpro_integrity($data) {
        $this->insert_event('local_icpro_integrity', (object) $data, 'eventtype', array_keys(\local_icpro\local\lockdown::EVENTS));
    }

    /**
     * Store an event with a known name.
     *
     * @param string $table
     * @param stdClass $data
     * @param string $field
     * @param string[] $known
     */
    private function insert_event(string $table, stdClass $data, string $field, array $known): void {
        global $DB;
        $row = $this->own_row($data);
        $session = $row ? $this->get_mappingid('local_icpro_session', $row->sessionid) : 0;
        if ($session && in_array($row->$field, $known, true)) {
            unset($row->id);
            $row->sessionid = $session;
            $DB->insert_record($table, $row);
        }
    }

    /**
     * Milestone.
     *
     * @param array $data
     */
    public function process_local_icpro_progress($data) {
        global $DB;
        $row = $this->own_row((object) $data);
        if ($row) {
            unset($row->id);
            $row->scaled = min(1, max(0, (float) $row->scaled));
            $row->watched = min(1, max(0, (float) $row->watched));
            $DB->insert_record('local_icpro_progress', $row);
        }
    }

    /**
     * Open answer with its grade.
     *
     * @param array $data
     */
    public function process_local_icpro_submission($data) {
        global $DB;
        $row = $this->own_row((object) $data);
        $session = $row ? $this->get_mappingid('local_icpro_session', $row->sessionid) : 0;
        if (!$session) {
            return;
        }
        $old = $row->id;
        unset($row->id);
        $row->sessionid = $session;
        $row->attemptid = (int) $row->attemptid;
        $row->graderid = $row->graderid ? (int) $this->get_mappingid('user', $row->graderid) : 0;
        $row->scaled = $row->scaled === null ? null : min(1, max(0, (float) $row->scaled));
        $id = $DB->insert_record('local_icpro_submission', $row);
        $this->waiting['recording'][$old] = $id;
        $this->waiting['submission'][$id] = $row->attemptid;
    }

    /**
     * Result of an embedded H5P.
     *
     * @param array $data
     */
    public function process_local_icpro_embedded($data) {
        $row = $this->own_row((object) $data);
        if ($row) {
            unset($row->id);
            $this->waiting['embedded'][] = $row;
        }
    }

    /**
     * Row for the new activity and the person on this site.
     *
     * @param stdClass $row
     * @return stdClass|null Null when the person is not there.
     */
    private function own_row(stdClass $row): ?stdClass {
        $row->userid = (int) $this->get_mappingid('user', $row->userid);
        $row->cmid = $this->task->get_moduleid();
        return $row->userid ? $row : null;
    }

    /**
     * Number of an item of the content bank on this site.
     *
     * @param int $old
     * @return int 0 when it is not there, or when the person who restores may not use it.
     */
    private function content(int $old): int {
        global $DB;
        $new = (int) $this->get_mappingid('contentbank_content', $old);
        if ($new) {
            return $new;
        }
        $row = $old && $this->task->is_samesite() ? $DB->get_record('contentbank_content', ['id' => $old]) : null;
        $context = $row ? context::instance_by_id($row->contextid, IGNORE_MISSING) : null;
        $me = (int) $this->task->get_userid();
        $public = $row && (int) $row->visibility === \core_contentbank\content::VISIBILITY_PUBLIC;
        $seen = $public || ($row && (int) $row->usercreated === $me);
        return $seen && $context && has_capability('moodle/contentbank:access', $context, $me) ? $old : 0;
    }

    /**
     * Attempts, items and texts have their new numbers now.
     */
    protected function after_restore_module() {
        global $DB;
        $cmid = $this->task->get_moduleid();
        $bank = $this->waiting['bank'] ?? 0;
        $context = $bank ? context::instance_by_id($bank, IGNORE_MISSING) : null;
        if ($bank && (!$context || !has_capability('moodle/contentbank:access', $context, $this->task->get_userid()))) {
            \local_icpro\local\config::save($cmid, ['poolcontextid' => 0]);
        }
        foreach (array_filter(array_unique(array_map([$this, 'content'], $this->waiting['pool'] ?? []))) as $contentid) {
            $DB->insert_record('local_icpro_pool', (object) ['cmid' => $cmid, 'contentid' => $contentid]);
        }
        foreach ($this->waiting['remedy'] ?? [] as $id => $old) {
            $DB->set_field('local_icpro_remedy', 'contentid', $this->content($old), ['id' => $id]);
        }
        foreach (['session', 'submission'] as $table) {
            foreach ($this->waiting[$table] ?? [] as $id => $old) {
                $new = $old ? (int) $this->get_mappingid('h5pactivity_attempt', $old) : 0;
                $DB->set_field('local_icpro_' . $table, 'attemptid', $new, ['id' => $id]);
            }
        }
        // Files need the old and the new context. Both are unknown while the settings of the module are read.
        foreach ($this->waiting['recording'] ?? [] as $old => $new) {
            $this->set_mapping('local_icpro_submission', $old, $new, true);
        }
        $this->add_related_files('local_icpro', 'recording', 'local_icpro_submission');
        $this->restore_blueprint($cmid);
        $this->restore_embedded($cmid);
    }

    /**
     * Keep the link to a master on the same site.
     *
     * @param int $cmid
     */
    private function restore_blueprint(int $cmid): void {
        global $DB;
        $row = $this->waiting['blueprint'] ?? null;
        $contentid = $row ? $this->content((int) $row->contentid) : 0;
        $allowed = \local_icpro\studio\blueprints::may_change($cmid, (int) $this->task->get_userid());
        if ($contentid) {
            $DB->insert_record('local_icpro_blueprint', (object) [
                'contentid' => $contentid,
                'cmid' => $cmid,
                'contenthash' => $row->contenthash,
                'autosync' => $allowed && !empty($row->autosync) ? 1 : 0,
                'regrade' => empty($row->regrade) ? 0 : 1,
                'status' => empty($row->status) ? 0 : 1,
                'usermodified' => $this->task->get_userid(),
                'timecreated' => time(),
                'timesynced' => (int) $row->timesynced,
            ]);
        }
    }

    /**
     * Results of embedded H5P, found by the names of the files.
     *
     * @param int $cmid
     */
    private function restore_embedded(int $cmid): void {
        global $DB;
        if (empty($this->waiting['embedded'])) {
            return;
        }
        [, $cm] = get_course_and_cm_from_cmid($cmid);
        $keys = array_flip(\local_icpro\gradebook\embedded_sync::items($cm));
        foreach ($this->waiting['embedded'] as $row) {
            if (isset($keys[$row->filename]) && $row->maxscore > 0) {
                $DB->insert_record('local_icpro_embedded', (object) ['cmid' => $cmid, 'userid' => $row->userid,
                    'itemkey' => $keys[$row->filename], 'rawscore' => (float) $row->rawscore, 'maxscore' => (float) $row->maxscore,
                    'scaled' => min(1, max(0, (float) $row->scaled)), 'timemodified' => (int) $row->timemodified]);
            }
        }
    }
}
