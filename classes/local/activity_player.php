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

use local_icpro\shield\formula_exception;

/**
 * Player for H5P activities.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_player extends base_player {
    #[\Override]
    public function render(\renderer_base $output): string {
        global $PAGE, $USER;
        if ($this->cm->modname !== 'h5pactivity') {
            throw new \moodle_exception('invalidcoursemodule');
        }
        require_capability('mod/h5pactivity:view', $this->cm->context);
        $config = config::get($this->cm->id);
        if (!config::needs_player($config)) {
            redirect(new \moodle_url('/mod/h5pactivity/view.php', ['id' => $this->cm->id]));
        }
        $teacher = lockdown::is_exempt($config);
        if (!$teacher) {
            lockdown::verify_header($config, $PAGE->url);
            if (!lockdown::is_browser_allowed($config)) {
                return $this->message($output, 'needseb', ['cmid' => (int) $this->cm->id]);
            }
        }
        if (!isloggedin() || isguestuser()) {
            return $this->message($output, 'needlogin');
        }
        $left = session::attempts_left($config, $this->cm->instance, $USER->id);
        if ($left === 0) {
            return $this->message($output, 'noattempts');
        }
        $session = session::open($config, $USER->id);
        try {
            $items = $this->items($config, $session);
        } catch (formula_exception $e) {
            if (!$teacher) {
                throw new \moodle_exception('error_formula_learner', 'local_icpro', '', null, $e->getMessage());
            }
            throw $e;
        }
        return $this->show($output, $config, $session, $items, $teacher, $left);
    }

    /**
     * Load the items of a session.
     *
     * @param \stdClass $config
     * @param \stdClass $session
     * @return \stdClass[]
     */
    private function items(\stdClass $config, \stdClass $session): array {
        global $DB;
        $options = (int) $DB->get_field('h5pactivity', 'displayoptions', ['id' => $this->cm->instance], MUST_EXIST);
        $display = \core_h5p\helper::decode_display_options((new \core_h5p\factory())->get_core(), $options);
        if (config::controls_results($config)) {
            // These buttons would hand out the package or lead around the player.
            $display = (object) ['frame' => false, 'export' => false, 'embed' => false, 'copyright' => false];
        }
        $items = [];
        foreach ($session->items as $number => $item) {
            $file = session::file($this->cm->id, (int) $item->id);
            $loaded = $this->load(self::url_of($file), $display, $config, session::seed($session, $number));
            $loaded->index = $number;
            $loaded->number = $number + 1;
            $loaded->first = $number === 0;
            $items[] = $loaded;
        }
        return $items;
    }

    /**
     * The page with the items.
     *
     * @param \renderer_base $output
     * @param \stdClass $config
     * @param \stdClass $session
     * @param \stdClass[] $items
     * @param bool $teacher
     * @param int|null $left
     * @return string
     */
    private function show(
        \renderer_base $output,
        \stdClass $config,
        \stdClass $session,
        array $items,
        bool $teacher,
        ?int $left
    ): string {
        $single = config::single_submission($config);
        $lockdown = $teacher ? 0 : $config->lockdown;
        $state = json_decode((string) $session->clientstate);
        // The player compares these with what is on the device, to go on with the newer work.
        $before = (string) $session->pageid;
        $age = is_object($state) ? max(0, time() - (int) $session->timemodified) : null;
        $data = [
            'items' => $items,
            'several' => count($items) > 1,
            'single' => $single,
            'preview' => $teacher,
            'overlay' => $lockdown >= config::LOCKDOWN_STRICT,
            'logged' => $lockdown === config::LOCKDOWN_LOG,
            'bar' => $single || $lockdown || $config->offline,
            'left' => $left,
            'limited' => $left !== null,
            'remedies' => $config->remediate ? remediation::for_player($this->cm) : [],
            'title' => $this->cm->get_formatted_name(['escape' => false]),
        ];
        return $this->page($output, $data, [
            'mode' => 'activity',
            'page' => session::new_page($session),
            'token' => $session->token,
            'items' => array_column($items, 'cid'),
            'state' => is_object($state) ? $state : new \stdClass(),
            'stateage' => $age,
            'before' => $before,
            'single' => $single,
            'offline' => (bool) ($config->offline || $config->shield),
            'telemetry' => (bool) $config->telemetry,
            'lockdown' => $lockdown,
            'remediate' => (bool) $config->remediate,
            'worked' => max(0, time() - $session->timecreated),
        ]);
    }
}
