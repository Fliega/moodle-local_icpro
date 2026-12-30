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

namespace local_icpro\form;

use local_icpro\local\config;
use local_icpro\local\package;
use local_icpro\local\pool;

/**
 * Section "Interactive Content Pro" in the settings of an activity.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class module_section {
    /** @var string Prefix of all fields. */
    private const PREFIX = 'icpro_';

    /**
     * Whether the current person may see and store the section.
     *
     * @param string $modulename
     * @param \context $context Module or course.
     * @return bool
     */
    public static function applies(string $modulename, \context $context): bool {
        return config::site_enabled() && ($modulename === 'h5pactivity' || in_array($modulename, config::EMBEDDING, true))
            && has_capability('local/icpro:configure', $context);
    }

    /**
     * Add the fields.
     *
     * @param \moodleform_mod $formwrapper
     * @param \MoodleQuickForm $mform
     */
    public static function add(\moodleform_mod $formwrapper, \MoodleQuickForm $mform): void {
        $current = $formwrapper->get_current();
        $context = $formwrapper->get_context();
        if (!self::applies((string) $current->modulename, $context)) {
            return;
        }
        $cmid = (int) ($current->coursemodule ?? 0);
        $mform->addElement('header', 'icpro_header', get_string('pluginname', 'local_icpro'));
        if ($current->modulename === 'h5pactivity') {
            self::add_activity_fields($mform, $context, $cmid);
        } else {
            self::add_embedding_fields($mform);
        }
        if ($cmid) {
            foreach ((array) config::get($cmid) as $name => $value) {
                $mform->setDefault(self::PREFIX . $name, $value);
            }
            $mform->setDefault('icpro_poolitems', pool::chosen_ids($cmid));
        }
    }

    /**
     * Fields for pages, books, lessons and labels.
     *
     * @param \MoodleQuickForm $mform
     */
    private static function add_embedding_fields(\MoodleQuickForm $mform): void {
        self::checkbox($mform, 'embedded');
        $mform->addElement('text', 'icpro_embeddedmax', get_string('embeddedmax', 'local_icpro'), ['size' => 5]);
        $mform->setType('icpro_embeddedmax', PARAM_INT);
        $mform->setDefault('icpro_embeddedmax', 100);
        $mform->hideIf('icpro_embeddedmax', 'icpro_embedded');
    }

    /**
     * Fields for H5P activities.
     *
     * @param \MoodleQuickForm $mform
     * @param \context $context
     * @param int $cmid 0 for a new activity.
     */
    private static function add_activity_fields(\MoodleQuickForm $mform, \context $context, int $cmid): void {
        self::checkbox($mform, 'shield');
        self::checkbox($mform, 'reveal');
        $mform->hideIf('icpro_reveal', 'icpro_shield');
        self::checkbox($mform, 'formulas');
        $levels = [];
        foreach (['off', 'log', 'strict', 'seb'] as $key => $name) {
            $levels[$key] = get_string('lockdown_' . $name, 'local_icpro');
        }
        self::select($mform, 'lockdown', $levels);
        $mform->addElement('textarea', 'icpro_sebkeys', get_string('sebkeys', 'local_icpro'), ['rows' => 3, 'cols' => 66]);
        $mform->setType('icpro_sebkeys', PARAM_RAW);
        $mform->addHelpButton('icpro_sebkeys', 'sebkeys', 'local_icpro');
        $mform->hideIf('icpro_sebkeys', 'icpro_lockdown', 'neq', config::LOCKDOWN_SEB);
        self::checkbox($mform, 'offline');
        self::checkbox($mform, 'telemetry');

        self::select($mform, 'poolmode', [
            config::POOL_OFF => get_string('poolmode_off', 'local_icpro'),
            config::POOL_CHOSEN => get_string('poolmode_chosen', 'local_icpro'),
            config::POOL_BANK => get_string('poolmode_bank', 'local_icpro'),
        ]);
        $items = pool::available_items($context, $cmid);
        $mform->addElement('autocomplete', 'icpro_poolitems', get_string('poolitems', 'local_icpro'), $items, ['multiple' => true]);
        $mform->hideIf('icpro_poolitems', 'icpro_poolmode', 'neq', config::POOL_CHOSEN);
        $banks = pool::available_banks($context, $cmid);
        $mform->addElement('select', 'icpro_poolcontextid', get_string('poolcontextid', 'local_icpro'), $banks);
        $mform->hideIf('icpro_poolcontextid', 'icpro_poolmode', 'neq', config::POOL_BANK);
        $mform->addElement('text', 'icpro_poolcount', get_string('poolcount', 'local_icpro'), ['size' => 4]);
        $mform->setType('icpro_poolcount', PARAM_INT);
        $mform->setDefault('icpro_poolcount', 5);
        $mform->hideIf('icpro_poolcount', 'icpro_poolmode', 'eq', config::POOL_OFF);

        $mform->addElement('text', 'icpro_maxattempts', get_string('maxattempts', 'local_icpro'), ['size' => 4]);
        $mform->setType('icpro_maxattempts', PARAM_INT);
        $mform->addHelpButton('icpro_maxattempts', 'maxattempts', 'local_icpro');
        self::checkbox($mform, 'remediate');
        $mform->hideIf('icpro_remediate', 'icpro_shield', 'checked');
        self::checkbox($mform, 'manual');
        $modes = [];
        foreach (['keep', 'on', 'off'] as $key => $name) {
            $modes[$key] = get_string('mode_' . $name, 'local_icpro');
        }
        foreach (['retrymode', 'solutionmode'] as $name) {
            self::select($mform, $name, $modes);
            $mform->setAdvanced('icpro_' . $name);
        }
        self::checkbox($mform, 'brand');
        $mform->setAdvanced('icpro_brand');
    }

    /**
     * One checkbox with help.
     *
     * @param \MoodleQuickForm $mform
     * @param string $name
     */
    private static function checkbox(\MoodleQuickForm $mform, string $name): void {
        $mform->addElement('advcheckbox', self::PREFIX . $name, get_string($name, 'local_icpro'));
        $mform->addHelpButton(self::PREFIX . $name, $name, 'local_icpro');
    }

    /**
     * One menu with help.
     *
     * @param \MoodleQuickForm $mform
     * @param string $name
     * @param array $options
     */
    private static function select(\MoodleQuickForm $mform, string $name, array $options): void {
        $mform->addElement('select', self::PREFIX . $name, get_string($name, 'local_icpro'), $options);
        $mform->addHelpButton(self::PREFIX . $name, $name, 'local_icpro');
    }

    /**
     * Check the values.
     *
     * @param array $data
     * @return string[] Errors by field name.
     */
    public static function validate(array $data): array {
        $errors = [];
        if (
            isset($data['icpro_embeddedmax']) && !empty($data['icpro_embedded'])
                && ($data['icpro_embeddedmax'] < 1 || $data['icpro_embeddedmax'] > 10000)
        ) {
            $errors['icpro_embeddedmax'] = get_string('error_range', 'local_icpro', ['min' => 1, 'max' => 10000]);
        }
        if (!isset($data['icpro_shield'])) {
            return $errors;
        }
        if (
            (int) $data['icpro_lockdown'] === config::LOCKDOWN_SEB
                && !preg_match('/\b[0-9a-f]{64}\b/i', $data['icpro_sebkeys'] ?? '')
        ) {
            $errors['icpro_sebkeys'] = get_string('error_sebkeys', 'local_icpro');
        }
        if ($data['icpro_poolmode']) {
            return $errors + self::validate_pool($data);
        }
        $file = self::package_from_draft((int) ($data['packagefile'] ?? 0));
        return $file ? $errors + self::validate_package($data, $file) : $errors;
    }

    /**
     * Check the package of the activity.
     *
     * @param array $data
     * @param \stored_file $file
     * @return string[]
     */
    private static function validate_package(array $data, \stored_file $file): array {
        // The form prints errors as they are, and these hold names from the package.
        $errors = [];
        $problems = $data['icpro_shield'] ? package::shield_problems($file) : [];
        if ($problems) {
            $errors['icpro_shield'] = get_string('error_shieldtype', 'local_icpro', s(implode(', ', $problems)));
        }
        [, $problem] = !empty($data['icpro_formulas']) ? package::formulas($file) : [false, ''];
        if ($problem !== '') {
            $errors['icpro_formulas'] = s($problem);
        }
        return $errors;
    }

    /**
     * Check the pool.
     *
     * @param array $data
     * @return string[]
     */
    private static function validate_pool(array $data): array {
        $count = (int) ($data['icpro_poolcount'] ?? 0);
        $ids = pool::ids_from_form($data);
        if (!$ids) {
            $field = (int) $data['icpro_poolmode'] === config::POOL_CHOSEN ? 'icpro_poolitems' : 'icpro_poolcontextid';
            return [$field => get_string('error_poolempty', 'local_icpro')];
        }
        if ($count < 1 || $count > min(100, count($ids))) {
            return ['icpro_poolcount' => get_string('error_range', 'local_icpro', ['min' => 1, 'max' => min(100, count($ids))])];
        }
        if ($data['icpro_shield']) {
            foreach ($ids as $id) {
                $file = pool::file($id);
                $problems = $file ? package::shield_problems($file) : [];
                if ($problems) {
                    return ['icpro_shield' => get_string('error_shieldtype', 'local_icpro', s(implode(', ', $problems)))];
                }
            }
        }
        return [];
    }

    /**
     * The package in the draft area of the form.
     *
     * @param int $draftid
     * @return \stored_file|null
     */
    private static function package_from_draft(int $draftid): ?\stored_file {
        global $USER;
        if (!$draftid) {
            return null;
        }
        $files = get_file_storage()->get_area_files(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftid,
            'id DESC',
            false
        );
        return reset($files) ?: null;
    }

    /**
     * A lesson has two grade items while its H5P are graded. Core fills one field from both, and the last one wins.
     *
     * @param \moodleform_mod $formwrapper
     * @param \MoodleQuickForm $mform
     */
    public static function show_own_grade($formwrapper, $mform): void {
        $current = $formwrapper->get_current();
        if (($current->modulename ?? '') !== 'lesson' || empty($current->instance)) {
            return;
        }
        $item = \grade_item::fetch(['courseid' => $current->course, 'itemtype' => 'mod', 'itemmodule' => 'lesson',
            'iteminstance' => $current->instance, 'itemnumber' => 0]);
        if ($item && $mform->elementExists('gradepass')) {
            $mform->setDefault('gradepass', format_float($item->gradepass, $item->get_decimals()));
        }
        if ($item && $mform->elementExists('gradecat')) {
            $mform->setDefault('gradecat', $item->categoryid);
        }
    }

    /**
     * Store the section.
     *
     * @param \stdClass $data
     */
    public static function save(\stdClass $data): void {
        $context = \context_module::instance($data->coursemodule);
        if (!self::applies($data->modulename, $context)) {
            return;
        }
        $values = [];
        foreach ((array) $data as $name => $value) {
            if (str_starts_with($name, self::PREFIX)) {
                $values[substr($name, strlen(self::PREFIX))] = $value;
            }
        }
        if (!$values) {
            // Saved by code that does not know the section, for example a web service.
            return;
        }
        $cmid = (int) $data->coursemodule;
        $ids = $values['poolitems'] ?? [];
        unset($values['poolitems'], $values['rubric']);
        if (isset($values['poolcontextid']) && !pool::may_use_bank((int) $values['poolcontextid'], $cmid)) {
            $values['poolcontextid'] = 0;
        }
        config::save($cmid, $values);
        if ($data->modulename === 'h5pactivity') {
            pool::choose($cmid, (array) $ids);
            self::warn_about_formulas($cmid);
        } else {
            \local_icpro\gradebook\embedded_sync::settings_changed($cmid);
            \local_icpro\gradebook\embedded_sync::restore_grade_item($cmid);
        }
    }

    /**
     * Learners would read the formulas themselves while the setting is off.
     *
     * @param int $cmid
     */
    private static function warn_about_formulas(int $cmid): void {
        $config = config::get($cmid);
        $file = $config->formulas || $config->poolmode ? null : package::of_activity($cmid);
        if ($file && package::formulas($file)[0]) {
            \core\notification::warning(get_string('formulas_off', 'local_icpro'));
        }
    }
}
