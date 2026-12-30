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

/**
 * Reads and writes H5P packages.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class package {
    /** @var int Largest content.json that is read, in bytes. */
    private const MAXJSON = 20971520;

    /**
     * Library, title and parameters of a package.
     *
     * @param \stored_file $file
     * @return \stdClass With library, title, language, params and json (the whole h5p.json).
     */
    public static function read(\stored_file $file): \stdClass {
        $zip = self::open($file);
        try {
            $json = self::json($zip, 'h5p.json');
            $params = self::json($zip, 'content/content.json');
        } finally {
            $zip->close();
        }
        if (!is_string($json->mainLibrary ?? null)) {
            throw new \moodle_exception('error_package', 'local_icpro');
        }
        return (object) [
            'library' => $json->mainLibrary,
            'title' => is_string($json->title ?? null) ? $json->title : '',
            'language' => is_string($json->language ?? null) ? $json->language : 'und',
            'params' => $params,
            'json' => $json,
        ];
    }

    /**
     * Open a package.
     *
     * @param \stored_file $file
     * @return \ZipArchive
     */
    private static function open(\stored_file $file): \ZipArchive {
        $path = make_request_directory() . '/package.h5p';
        $file->copy_content_to($path);
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \moodle_exception('error_package', 'local_icpro');
        }
        return $zip;
    }

    /**
     * Object of a JSON file in a package.
     *
     * @param \ZipArchive $zip
     * @param string $name
     * @return \stdClass
     */
    private static function json(\ZipArchive $zip, string $name): \stdClass {
        $stat = $zip->statName($name);
        if (!$stat || $stat['size'] > self::MAXJSON) {
            throw new \moodle_exception('error_package', 'local_icpro');
        }
        $data = json_decode($zip->getFromName($name));
        if (!is_object($data)) {
            throw new \moodle_exception('error_package', 'local_icpro');
        }
        return $data;
    }

    /**
     * Package of an H5P activity.
     *
     * @param int $cmid
     * @return \stored_file|null
     */
    public static function of_activity(int $cmid): ?\stored_file {
        $context = \context_module::instance($cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_h5pactivity', 'package', 0, 'id', false);
        return reset($files) ?: null;
    }

    /**
     * Parameters by the hash of the package, kept so that an attempt is marked with the version it began with.
     *
     * @param \stored_file $file
     * @return \stdClass With library and params.
     */
    public static function snapshot(\stored_file $file): \stdClass {
        global $DB;
        $hash = $file->get_contenthash();
        $row = $DB->get_record('local_icpro_snapshot', ['contenthash' => $hash]);
        if (!$row) {
            $content = self::read($file);
            $row = (object) [
                'contenthash' => $hash,
                'library' => $content->library,
                'params' => json_encode($content->params),
                'timecreated' => time(),
            ];
            try {
                $DB->insert_record('local_icpro_snapshot', $row);
            } catch (\dml_write_exception $e) {
                // Somebody else opened the same package at this moment.
                if (!$DB->record_exists('local_icpro_snapshot', ['contenthash' => $hash])) {
                    throw $e;
                }
            }
        }
        return (object) ['library' => $row->library, 'params' => json_decode($row->params)];
    }

    /**
     * Stored parameters.
     *
     * @param string $hash
     * @return \stdClass|null With library and params.
     */
    public static function from_snapshot(string $hash): ?\stdClass {
        global $DB;
        $row = $DB->get_record('local_icpro_snapshot', ['contenthash' => $hash]);
        return $row ? (object) ['library' => $row->library, 'params' => json_decode($row->params)] : null;
    }

    /**
     * Reasons why the answers of a package cannot be hidden.
     *
     * @param \stored_file $file
     * @return string[] Names of content types.
     */
    public static function shield_problems(\stored_file $file): array {
        try {
            $content = self::read($file);
        } catch (\moodle_exception $e) {
            // The activity itself tells that the file is not a package.
            return [];
        }
        return json_sanitizer::unsupported($content->params, $content->library);
    }

    /**
     * Look at the formulas of a package.
     *
     * @param \stored_file $file
     * @return array Whether a text defines a number, and the first problem or an empty text.
     */
    public static function formulas(\stored_file $file): array {
        try {
            $content = self::read($file);
        } catch (\moodle_exception $e) {
            return [false, ''];
        }
        $defined = (bool) preg_match('/\{\{#?\s*[A-Za-z_]\w*\s*=(?!=)/', json_encode($content->params, JSON_UNESCAPED_UNICODE));
        try {
            (new \local_icpro\shield\formula_engine(1))->apply($content->params, $content->library);
        } catch (\local_icpro\shield\formula_exception $e) {
            return [$defined, $e->getMessage()];
        }
        return [$defined, ''];
    }

    /**
     * Copy of a package with other parameters.
     *
     * @param \stored_file $file
     * @param \stdClass $params
     * @param string[] $extra Paths of files to add, by their name inside of the content folder.
     * @return string Path of the new package, in a folder that lives as long as the request.
     */
    public static function rewrite(\stored_file $file, \stdClass $params, array $extra = []): string {
        $path = make_request_directory() . '/package.h5p';
        $file->copy_content_to($path);
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \moodle_exception('error_package', 'local_icpro');
        }
        $zip->addFromString('content/content.json', json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($extra as $name => $source) {
            $zip->addFile($source, 'content/' . $name);
        }
        $zip->close();
        return $path;
    }

    /**
     * New package that uses the content types installed on this site.
     *
     * @param string $library Name of the main content type.
     * @param \stdClass $params
     * @param string $title
     * @param string[] $extra Paths of files to add, by their name inside of the content folder.
     * @return string Path of the package, in a folder that lives as long as the request.
     */
    public static function build(string $library, \stdClass $params, string $title, array $extra = []): string {
        $names = [$library => true];
        foreach (\local_icpro\shield\content_tree::nodes($params, $library) as $node) {
            $names[$node->library] = true;
        }
        $dependencies = [];
        foreach (array_keys($names) as $name) {
            $installed = self::installed($name);
            $dependencies[] = ['machineName' => $name, 'majorVersion' => (int) $installed->majorversion,
                'minorVersion' => (int) $installed->minorversion];
        }
        $title = \core_text::substr(trim($title) === '' ? 'H5P' : trim($title), 0, 250);
        $json = ['title' => $title, 'language' => 'und', 'mainLibrary' => $library, 'embedTypes' => ['iframe'],
            'license' => 'U', 'preloadedDependencies' => $dependencies];
        $path = make_request_directory() . '/package.h5p';
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE) !== true) {
            throw new \moodle_exception('error_package', 'local_icpro');
        }
        $zip->addFromString('h5p.json', json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('content/content.json', json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($extra as $name => $source) {
            $zip->addFile($source, 'content/' . $name);
        }
        $zip->close();
        return $path;
    }

    /**
     * Newest installed version of a content type.
     *
     * @param string $name
     * @return \stdClass
     */
    public static function installed(string $name): \stdClass {
        global $DB;
        $rows = $DB->get_records(
            'h5p_libraries',
            ['machinename' => $name, 'enabled' => 1],
            'majorversion DESC, minorversion DESC, patchversion DESC',
            '*',
            0,
            1
        );
        if (!$rows) {
            throw new \moodle_exception('error_library', 'local_icpro', '', $name);
        }
        return reset($rows);
    }

    /**
     * Name of a content type with its installed version, as content.json needs it.
     *
     * @param string $name
     * @return string
     */
    public static function versioned(string $name): string {
        $library = self::installed($name);
        return "$name {$library->majorversion}.{$library->minorversion}";
    }

    /**
     * Delete stored parameters that no session refers to.
     */
    public static function forget_unused(): void {
        global $DB;
        $rows = $DB->get_recordset_select(
            'local_icpro_snapshot',
            'timecreated < ?',
            [time() - 30 * DAYSECS],
            '',
            'id, contenthash'
        );
        foreach ($rows as $row) {
            $like = $DB->sql_like('items', '?');
            if (!$DB->record_exists_select('local_icpro_session', $like, ['%' . $row->contenthash . '%'])) {
                $DB->delete_records('local_icpro_snapshot', ['id' => $row->id]);
            }
        }
        $rows->close();
    }
}
