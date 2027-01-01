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
 * Settings of Interactive Content Pro.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// In Moodle 4.5, this category exists for administrators only, but managers need the page below.
if (!$ADMIN->locate('localplugins')) {
    $ADMIN->add('modules', new admin_category('localplugins', new lang_string('localplugins')));
}
$ADMIN->add('localplugins', new admin_category('local_icpro_category', new lang_string('pluginname', 'local_icpro')));
$ADMIN->add('local_icpro_category', new admin_externalpage(
    'local_icpro_bulk',
    new lang_string('bulk', 'local_icpro'),
    new moodle_url('/local/icpro/bulk.php'),
    'local/icpro:bulkmanage'
));

if ($hassiteconfig) {
    $page = new admin_settingpage('local_icpro_settings', new lang_string('settings', 'local_icpro'));
    if ($ADMIN->fulltree) {
        foreach (['enabled' => 1, 'recall' => 1] as $name => $default) {
            $page->add(new admin_setting_configcheckbox(
                'local_icpro/' . $name,
                new lang_string('setting_' . $name, 'local_icpro'),
                new lang_string('setting_' . $name . '_desc', 'local_icpro'),
                $default
            ));
        }
        $page->add(new admin_setting_configtext(
            'local_icpro/keepdays',
            new lang_string('setting_keepdays', 'local_icpro'),
            new lang_string('setting_keepdays_desc', 'local_icpro'),
            365,
            PARAM_INT
        ));

        $page->add(new admin_setting_heading(
            'local_icpro/brandheading',
            new lang_string('setting_brand', 'local_icpro'),
            new lang_string('setting_brand_desc', 'local_icpro')
        ));
        $page->add(new admin_setting_configcheckbox(
            'local_icpro/brandall',
            new lang_string('setting_brandall', 'local_icpro'),
            new lang_string('setting_brandall_desc', 'local_icpro'),
            0
        ));
        $setting = new admin_setting_configcolourpicker(
            'local_icpro/brandcolor',
            new lang_string('setting_brandcolor', 'local_icpro'),
            new lang_string('setting_brandcolor_desc', 'local_icpro'),
            ''
        );
        $setting->set_updatedcallback('\local_icpro\output\brand_revision::raise');
        $page->add($setting);
        $setting = new admin_setting_configtextarea(
            'local_icpro/brandcss',
            new lang_string('setting_brandcss', 'local_icpro'),
            new lang_string('setting_brandcss_desc', 'local_icpro'),
            '',
            PARAM_RAW
        );
        $setting->set_updatedcallback('\local_icpro\output\brand_revision::raise');
        $page->add($setting);

        $page->add(new admin_setting_heading(
            'local_icpro/aiheading',
            new lang_string('setting_ai', 'local_icpro'),
            new lang_string('setting_ai_desc', 'local_icpro')
        ));
        $page->add(new admin_setting_configcheckbox(
            'local_icpro/aienabled',
            new lang_string('setting_aienabled', 'local_icpro'),
            new lang_string('setting_aienabled_desc', 'local_icpro'),
            0
        ));
        $page->add(new admin_setting_configtext(
            'local_icpro/aiurl',
            new lang_string('setting_aiurl', 'local_icpro'),
            new lang_string('setting_aiurl_desc', 'local_icpro'),
            '',
            PARAM_URL
        ));
        $page->add(new admin_setting_configpasswordunmask(
            'local_icpro/aikey',
            new lang_string('setting_aikey', 'local_icpro'),
            new lang_string('setting_aikey_desc', 'local_icpro'),
            ''
        ));
        foreach (['aimodel', 'aiaudiomodel'] as $name) {
            $page->add(new admin_setting_configtext(
                'local_icpro/' . $name,
                new lang_string('setting_' . $name, 'local_icpro'),
                new lang_string('setting_' . $name . '_desc', 'local_icpro'),
                '',
                PARAM_TEXT
            ));
        }
        $page->add(new admin_setting_configtext(
            'local_icpro/aidaily',
            new lang_string('setting_aidaily', 'local_icpro'),
            new lang_string('setting_aidaily_desc', 'local_icpro'),
            20,
            PARAM_INT
        ));
        $page->add(new admin_setting_configexecutable(
            'local_icpro/pdftotext',
            new lang_string('setting_pdftotext', 'local_icpro'),
            new lang_string('setting_pdftotext_desc', 'local_icpro'),
            ''
        ));
    }
    $ADMIN->add('local_icpro_category', $page);
}

$settings = null;
