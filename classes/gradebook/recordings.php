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

namespace local_icpro\gradebook;

use local_icpro\local\config;
use local_icpro\local\groups;
use local_icpro\local\lockdown;
use local_icpro\local\session;
use local_icpro\local\submission_service;
use local_icpro\shield\content_tree;

/**
 * Stores recordings of learners.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recordings {
    /** @var int Largest recording, in bytes: about five minutes. */
    private const MAXBYTES = 31457280;

    /**
     * A recording, for the person who made it and for those who may grade it.
     *
     * @param \cm_info $cm
     * @param int $id Id of the answer.
     * @param string $name Name of the file.
     * @return \stored_file|null Null if it does not exist or belongs to somebody else.
     */
    public static function find(\cm_info $cm, int $id, string $name): ?\stored_file {
        global $DB, $USER;
        $userid = (int) $DB->get_field('local_icpro_submission', 'userid', ['id' => $id, 'cmid' => $cm->id]);
        if (
            !$userid || ($userid !== (int) $USER->id
                && !(has_capability('local/icpro:grade', $cm->context) && groups::may_see($cm, $userid)))
        ) {
            return null;
        }
        $file = get_file_storage()->get_file($cm->context->id, 'local_icpro', rubric_grader::FILEAREA, $id, '/', $name);
        return $file && !$file->is_directory() ? $file : null;
    }

    /**
     * Store an uploaded recording. A new one takes the place of the last one.
     *
     * @param \cm_info $cm
     * @param string $token Token of the session.
     * @param int $number Number of the H5P in the attempt.
     * @param string $subcontent
     * @param array $upload Entry of $_FILES.
     */
    public static function store(\cm_info $cm, string $token, int $number, string $subcontent, array $upload): void {
        global $USER;
        $config = config::get($cm->id);
        if (!$config->manual || isguestuser()) {
            throw new \moodle_exception('error_disabled', 'local_icpro');
        }
        lockdown::require_browser($config);
        $session = session::by_token($cm->id, $token);
        if ($session->state !== session::OPEN) {
            throw new \moodle_exception('error_submitted', 'local_icpro');
        }
        $part = self::part($config, $session, $number, $subcontent);
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            throw new \moodle_exception('error_upload', 'local_icpro');
        }
        if ($upload['size'] > self::MAXBYTES) {
            throw new \moodle_exception('error_toolarge', 'local_icpro');
        }
        self::check_wave($upload['tmp_name']);
        \core\antivirus\manager::scan_file($upload['tmp_name'], 'recording.wav', true);
        $id = rubric_grader::row_for_recording($session, $part);
        $storage = get_file_storage();
        $storage->delete_area_files($cm->context->id, 'local_icpro', rubric_grader::FILEAREA, $id);
        $storage->create_file_from_pathname([
            'contextid' => $cm->context->id,
            'component' => 'local_icpro',
            'filearea' => rubric_grader::FILEAREA,
            'itemid' => $id,
            'filepath' => '/',
            'filename' => 'recording.wav',
            'userid' => $USER->id,
        ], $upload['tmp_name']);
    }

    /**
     * Id of a recorder, as it is used for grading. Other ids are refused, so nobody can fill the disk with them.
     *
     * @param \stdClass $config
     * @param \stdClass $session
     * @param int $number
     * @param string $subcontent
     * @return string
     */
    public static function part(\stdClass $config, \stdClass $session, int $number, string $subcontent): string {
        $content = isset($session->items[$number]) ? session::content($config, $session, $number) : null;
        foreach ($content ? content_tree::nodes($content->params, $content->library) : [] as $node) {
            if ($node->library === 'H5P.AudioRecorder' && $node->id === $subcontent) {
                return $config->poolmode ? submission_service::pool_id($number, $subcontent) : $subcontent;
            }
        }
        throw new \moodle_exception('error_item', 'local_icpro');
    }

    /**
     * The first bytes have to be those of a WAV file.
     *
     * @param string $path
     */
    private static function check_wave(string $path): void {
        $start = (string) file_get_contents($path, false, null, 0, 12);
        if (substr($start, 0, 4) !== 'RIFF' || substr($start, 8, 4) !== 'WAVE') {
            throw new \moodle_exception('error_upload', 'local_icpro');
        }
    }

    /**
     * Address of the recording of an answer.
     *
     * @param \context $context
     * @param int $id
     * @return string|null
     */
    public static function url(\context $context, int $id): ?string {
        $files = get_file_storage()->get_area_files($context->id, 'local_icpro', rubric_grader::FILEAREA, $id, 'id', false);
        $file = reset($files);
        return $file ? \moodle_url::make_pluginfile_url(
            $context->id,
            'local_icpro',
            rubric_grader::FILEAREA,
            $id,
            '/',
            $file->get_filename()
        )->out(false) : null;
    }
}
