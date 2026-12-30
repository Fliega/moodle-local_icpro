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

/**
 * Closes the ways around the player: the core page for embedded H5P, the package files and the web service of core.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guard {
    /** @var string Page of core that shows an H5P. */
    private const EMBED = '/h5p/embed.php';

    /** @var string[] Pages that send files. The last two know a person by a token only. */
    private const FILES = ['/pluginfile.php', '/webservice/pluginfile.php', '/tokenpluginfile.php'];

    /**
     * Look at the request before the page starts.
     */
    public static function check_request(): void {
        global $SCRIPT;
        if ($SCRIPT === self::EMBED) {
            self::check_embed(optional_param('url', '', PARAM_LOCALURL));
        } else if (in_array($SCRIPT, self::FILES, true)) {
            self::check_file($SCRIPT);
        }
    }

    /**
     * Send an H5P to the own player when its activity needs it.
     *
     * @param string $url Address of the package.
     */
    private static function check_embed(string $url): void {
        if ($url === '' || during_initial_install()) {
            return;
        }
        $file = self::find_package($url);
        if (!$file) {
            return;
        }
        if ($file->get_component() === 'contentbank') {
            if (pool::is_shielded_item($file->get_itemid()) && !self::may_see_item($file->get_contextid())) {
                throw new \moodle_exception('error_protected', 'local_icpro');
            }
            return;
        }
        $context = \context::instance_by_id($file->get_contextid(), IGNORE_MISSING);
        if (!isloggedin() || !$context instanceof \context_module) {
            return;
        }
        $config = config::get($context->instanceid);
        if ($file->get_component() === 'mod_h5pactivity') {
            if (config::needs_player($config)) {
                redirect(new \moodle_url('/local/icpro/player.php', ['id' => $context->instanceid]));
            }
        } else if ($config->embedded && config::site_enabled() && optional_param('icpro', 1, PARAM_INT)) {
            redirect(new \moodle_url('/local/icpro/player.php', ['id' => $context->instanceid, 'url' => $url]));
        }
    }

    /**
     * File behind an address, found in the same way as core does it.
     *
     * @param string $url
     * @param bool $anybody Whether to find it also when the current person may not open it.
     * @return \stored_file|null Null when core will refuse the address too.
     */
    public static function find_package(string $url, bool $anybody = true): ?\stored_file {
        try {
            [$file] = \core_h5p\api::get_content_from_pluginfile_url($url, true, $anybody);
            return $file ?: null;
        } catch (\moodle_exception $e) {
            return null;
        }
    }

    /**
     * Whether a package belongs to a protected activity.
     *
     * @param \stored_file $file
     * @return bool
     */
    public static function holds_answers(\stored_file $file): bool {
        return !self::may_read_file(
            (int) $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            [(string) $file->get_itemid()],
            false
        );
    }

    /**
     * Whether the current person may see an item of the content bank with its answers.
     *
     * @param int $contextid
     * @return bool
     */
    private static function may_see_item(int $contextid): bool {
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        return $context && has_capability('moodle/contentbank:access', $context);
    }

    /**
     * Refuse files that hold the answers of a protected activity.
     *
     * @param string $script
     */
    private static function check_file(string $script): void {
        $args = explode('/', ltrim((string) get_file_argument(), '/'));
        if ($script === '/tokenpluginfile.php') {
            array_shift($args);
        }
        if (count($args) < 4) {
            return;
        }
        $contextid = (int) array_shift($args);
        $component = clean_param(array_shift($args), PARAM_COMPONENT);
        $area = clean_param(array_shift($args), PARAM_AREA);
        if (
            !in_array($component . '/' . $area, ['mod_h5pactivity/package', 'contentbank/public', 'core_h5p/export',
                'core_h5p/content'], true)
        ) {
            return;
        }
        // The other two pages find out later who is asking.
        $known = $script === '/pluginfile.php';
        if (!self::may_read_file($contextid, $component, $area, $args, $known)) {
            send_header_404();
            throw new \moodle_exception('error_protected', 'local_icpro');
        }
    }

    /**
     * Whether a file may be sent.
     *
     * @param int $contextid
     * @param string $component
     * @param string $area
     * @param string[] $args Rest of the path.
     * @param bool $known Whether the current person is the one who asks.
     * @return bool
     */
    public static function may_read_file(int $contextid, string $component, string $area, array $args, bool $known): bool {
        global $DB;
        if ($component === 'core_h5p') {
            $name = (string) end($args);
            if ($area === 'content') {
                $h5pid = \core_text::strtolower($name) === 'content.json' ? (int) $args[0] : 0;
            } else {
                $h5pid = preg_match('/(\d+)\.h5p$/', $name, $matches) ? (int) $matches[1] : 0;
            }
            $hash = $h5pid ? $DB->get_field('h5p', 'pathnamehash', ['id' => $h5pid]) : '';
            $file = $hash ? get_file_storage()->get_file_by_hash($hash) : null;
            if (!$file) {
                return true;
            }
            [$contextid, $component, $args] = [$file->get_contextid(), $file->get_component(), [$file->get_itemid()]];
        }
        if ($component === 'contentbank') {
            return !pool::is_shielded_item((int) $args[0]) || ($known && self::may_see_item($contextid));
        }
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        if ($component !== 'mod_h5pactivity' || !$context instanceof \context_module) {
            return true;
        }
        return !config::get($context->instanceid)->shield || ($known && self::may_see_answers($context));
    }

    /**
     * Whether the current person may see the answers of an activity.
     *
     * @param \context $context
     * @return bool
     */
    public static function may_see_answers(\context $context): bool {
        return has_any_capability(['mod/h5pactivity:reviewattempts', 'moodle/course:manageactivities'], $context);
    }

    /**
     * Refuse results that a browser sends past the player.
     *
     * @param string $function Name of the web service.
     * @param array $params
     */
    public static function check_webservice(string $function, array $params): void {
        if ($function !== 'core_xapi_statement_post') {
            return;
        }
        $values = array_values($params);
        if (($params['component'] ?? $values[0] ?? '') !== 'mod_h5pactivity') {
            return;
        }
        $data = json_decode((string) ($params['requestjson'] ?? $values[1] ?? ''));
        foreach (is_array($data) ? $data : [$data] as $statement) {
            // Read in the same way as the handler of the activity does it.
            $id = explode('?', \core_xapi\iri::extract((string) ($statement->object->id ?? ''), 'activity'))[0];
            $contextid = is_numeric($id) ? (int) $id : 0;
            $context = $contextid ? \context::instance_by_id($contextid, IGNORE_MISSING) : null;
            if ($context instanceof \context_module && config::controls_results(config::get($context->instanceid))) {
                throw new \moodle_exception('error_protected', 'local_icpro');
            }
        }
    }
}
