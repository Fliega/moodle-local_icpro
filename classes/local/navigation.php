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
 * Links to the pages of the plugin.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class navigation {
    /** @var array[] Pages of an activity: file, needed right. */
    private const MODULE = [
        'analytics' => ['analytics.php', 'local/icpro:viewanalytics'],
        'grade' => ['grade.php', 'local/icpro:grade'],
        'live' => ['live.php', 'local/icpro:hostlive'],
        'remedy' => ['remedy.php', 'local/icpro:configure'],
    ];

    /** @var array[] Pages of a course. */
    private const COURSE = [
        'convert' => ['convert.php', 'local/icpro:convert'],
        'access' => ['access.php', 'local/icpro:convert'],
        'studio' => ['studio.php', 'local/icpro:useai'],
        'blueprint' => ['blueprint.php', 'local/icpro:manageblueprints'],
    ];

    /**
     * Add one link to the menu of an activity or a course.
     *
     * @param \settings_navigation $nav
     * @param \context $context
     */
    public static function extend(\settings_navigation $nav, \context $context): void {
        global $PAGE;
        if (!config::site_enabled()) {
            return;
        }
        if ($context instanceof \context_module && $PAGE->cm && $PAGE->cm->modname === 'h5pactivity') {
            $tabs = self::tabs($context, $PAGE->cm->id);
            $node = $nav->find('modulesettings', \navigation_node::TYPE_SETTING);
        } else if ($context instanceof \context_course && (int) $context->instanceid !== SITEID) {
            $tabs = self::tabs($context, $context->instanceid);
            $node = $nav->find('courseadmin', \navigation_node::TYPE_COURSE);
        }
        if (!empty($tabs) && !empty($node)) {
            $node->add(
                get_string('pluginname', 'local_icpro'),
                reset($tabs)->url,
                \navigation_node::TYPE_SETTING,
                null,
                'local_icpro',
                new \pix_icon('icon', '', 'local_icpro')
            );
        }
    }

    /**
     * Pages the current person may open.
     *
     * @param \context $context Module or course.
     * @param int $id Course module or course id.
     * @return \stdClass[] With url, name, by key.
     */
    public static function tabs(\context $context, int $id): array {
        $tabs = [];
        foreach ($context instanceof \context_module ? self::MODULE : self::COURSE as $key => [$file, $capability]) {
            if (!has_capability($capability, $context) || ($key === 'studio' && !\local_icpro\studio\ai_client::is_enabled())) {
                continue;
            }
            $name = $context instanceof \context_module ? 'id' : 'courseid';
            $tabs[$key] = (object) [
                'url' => new \moodle_url('/local/icpro/' . $file, [$name => $id]),
                'name' => get_string('tab_' . $key, 'local_icpro'),
            ];
        }
        return $tabs;
    }

    /**
     * Prepare a page of an activity.
     *
     * @param int $cmid
     * @param string $tab
     * @param array $params More parameters of the address.
     * @return \cm_info
     */
    public static function module_page(int $cmid, string $tab, array $params = []): \cm_info {
        global $PAGE;
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'h5pactivity');
        require_login($course, false, $cm);
        [$file, $capability] = self::MODULE[$tab];
        require_capability($capability, $cm->context);
        $PAGE->set_url(new \moodle_url('/local/icpro/' . $file, ['id' => $cm->id] + $params));
        self::set_up(get_string('tab_' . $tab, 'local_icpro'), $cm->get_formatted_name());
        $PAGE->activityheader->disable();
        return $cm;
    }

    /**
     * Prepare a page of a course.
     *
     * @param int $courseid
     * @param string $tab
     * @param array $params More parameters of the address.
     * @return \stdClass Course.
     */
    public static function course_page(int $courseid, string $tab, array $params = []): \stdClass {
        global $PAGE;
        $course = get_course($courseid);
        require_login($course, false);
        [$file, $capability] = self::COURSE[$tab];
        require_capability($capability, \context_course::instance($course->id));
        $PAGE->set_url(new \moodle_url('/local/icpro/' . $file, ['courseid' => $course->id] + $params));
        self::set_up(get_string('tab_' . $tab, 'local_icpro'), format_string($course->fullname));
        return $course;
    }

    /**
     * Titles and layout.
     *
     * @param string $title
     * @param string $heading
     */
    private static function set_up(string $title, string $heading): void {
        global $PAGE;
        if (!config::site_enabled()) {
            throw new \moodle_exception('error_disabled', 'local_icpro');
        }
        $PAGE->set_pagelayout('incourse');
        $PAGE->set_title($title . ' | ' . $heading);
        $PAGE->set_heading($heading);
        $PAGE->add_body_class('limitedwidth');
        $PAGE->set_secondary_active_tab('local_icpro');
    }

    /**
     * Tabs of the pages.
     *
     * @param string $current
     * @return string HTML.
     */
    public static function render_tabs(string $current): string {
        global $OUTPUT, $PAGE;
        $cm = $PAGE->cm;
        $context = $cm ? $cm->context : \context_course::instance($PAGE->course->id);
        $list = [];
        foreach (self::tabs($context, (int) ($cm ? $cm->id : $PAGE->course->id)) as $key => $tab) {
            $list[] = ['url' => $tab->url->out(false), 'name' => $tab->name, 'active' => $key === $current];
        }
        return $OUTPUT->render_from_template('local_icpro/tabs', ['tabs' => $list,
            'title' => get_string('tab_' . $current, 'local_icpro')]);
    }

    /**
     * Layout of pages that live in a frame or fill the screen: no menus, and no links to the next activity.
     *
     * @param \moodle_page $page
     */
    public static function bare(\moodle_page $page): void {
        $page->set_pagelayout('embedded');
        $page->activityheader->disable();
        if (method_exists($page, 'set_show_navigation_footer')) {
            // Moodle 5.3 and later.
            $page->set_show_navigation_footer(false);
        }
    }
}
