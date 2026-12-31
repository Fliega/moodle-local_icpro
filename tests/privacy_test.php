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

namespace local_icpro;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_icpro\local\config;
use local_icpro\local\session;
use local_icpro\local\submission_service;
use local_icpro\privacy\provider;

/**
 * Personal data, and backup with restore.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\privacy\provider
 * @covers \local_icpro\local\user_data
 * @covers \backup_local_icpro_plugin
 * @covers \restore_local_icpro_plugin
 */
final class privacy_test extends \core_privacy\tests\provider_testcase {
    /**
     * Activity with a graded attempt of two learners and a live round.
     *
     * @return array Course module, learners and teacher.
     */
    private function prepare(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        $essay = $generator->part('H5P.Essay', ['taskDescription' => 'Describe a leaf'], 'e');
        $cm = $generator->activity(
            $course,
            $generator->question_set([$generator->choice('q'), $essay]),
            ['shield' => 1, 'manual' => 1, 'telemetry' => 1, 'lockdown' => 1]
        );
        $users = [$this->getDataGenerator()->create_and_enrol($course, 'student'),
            $this->getDataGenerator()->create_and_enrol($course, 'student')];
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $live = \local_icpro\live\session_manager::create($cm, 20);
        $live = \local_icpro\live\session_manager::control($live, 'next');
        $config = config::get($cm->id);
        foreach ($users as $user) {
            $this->setUser($user);
            $session = session::open($config, (int) $user->id);
            \local_icpro\analytics\telemetry::record(
                $config,
                $session,
                [(object) ['type' => 'opened'], (object) ['type' => 'copy']]
            );
            (new submission_service($cm, $config))->submit(
                $session->token,
                'a',
                $generator->statements(['q' => '1', 'e' => 'Leaf of ' . $user->id]),
                5
            );
            \local_icpro\live\session_manager::join($live, (int) $user->id, 'Name' . $user->id);
            \local_icpro\live\session_manager::answer($live, (int) $user->id, 0, [0]);
        }
        $this->setUser($teacher);
        foreach (\local_icpro\gradebook\rubric_grader::answers($cm, false) as $answer) {
            \local_icpro\gradebook\rubric_grader::grade($cm, (int) $answer->id, [], 80, 'Fine');
            get_file_storage()->create_file_from_string(['contextid' => $cm->context->id, 'component' => 'local_icpro',
                'filearea' => 'recording', 'itemid' => $answer->id, 'filepath' => '/', 'filename' => 'speech.webm',
                'userid' => $answer->userid], 'sound of ' . $answer->userid);
        }
        $this->setAdminUser();
        return [$cm, $users, $teacher];
    }

    /**
     * Every table with personal data is described.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('local_icpro'))->get_collection();
        $names = array_map(fn($item) => $item->get_name(), $items);
        foreach (array_merge(local\user_data::TABLES, array_keys(local\user_data::STAFF)) as $table) {
            $this->assertContains('local_icpro_' . $table, $names);
        }
        foreach ($items as $item) {
            foreach ($item->get_privacy_fields() ?: [] as $text) {
                $this->assertTrue(get_string_manager()->string_exists($text, 'local_icpro'), $text);
            }
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'local_icpro'), $item->get_summary());
        }
    }

    /**
     * Find, export and delete.
     */
    public function test_export_and_delete(): void {
        global $DB;
        [$cm, [$first, $second], $teacher] = $this->prepare();
        foreach ([$first, $second, $teacher] as $user) {
            $this->assertEquals([$cm->context->id], provider::get_contexts_for_userid((int) $user->id)->get_contextids());
        }
        $list = new userlist($cm->context, 'local_icpro');
        provider::get_users_in_context($list);
        // The administrator made the settings of the activity.
        $people = [$first->id, $second->id, $teacher->id, get_admin()->id];
        $this->assertEqualsCanonicalizing($people, $list->get_userids());

        provider::export_user_data(new approved_contextlist($first, 'local_icpro', [$cm->context->id]));
        $root = get_string('pluginname', 'local_icpro');
        $data = writer::with_context($cm->context)->get_data([$root, get_string('privacy:path:submission', 'local_icpro')]);
        $this->assertCount(1, $data->rows);
        $this->assertSame('Leaf of ' . $first->id, $data->rows[0]->response);
        $this->assertNotEmpty(
            writer::with_context($cm->context)->get_data([$root, get_string('privacy:path:live', 'local_icpro')])
        );

        $files = writer::with_context($cm->context)->get_files([$root, get_string('privacy:path:submission', 'local_icpro')]);
        $this->assertCount(1, $files);
        provider::delete_data_for_user(new approved_contextlist($first, 'local_icpro', [$cm->context->id]));
        foreach (['session', 'telemetry', 'integrity', 'submission'] as $table) {
            $this->assertFalse($DB->record_exists('local_icpro_' . $table, ['userid' => $first->id]), $table);
            $this->assertTrue($DB->record_exists('local_icpro_' . $table, ['userid' => $second->id]), $table);
        }
        $this->assertFalse($DB->record_exists('local_icpro_live_player', ['userid' => $first->id]));
        provider::delete_data_for_users(new approved_userlist($cm->context, 'local_icpro', [$teacher->id]));
        $this->assertEquals([0], $DB->get_fieldset_select('local_icpro_submission', 'graderid', ''));
        provider::delete_data_for_all_users_in_context($cm->context);
        $tables = ['session', 'telemetry', 'integrity', 'submission', 'progress', 'recall', 'live', 'live_player', 'live_answer'];
        foreach ($tables as $table) {
            $this->assertSame(0, $DB->count_records('local_icpro_' . $table), $table);
        }
    }

    /**
     * A teacher who only changed settings or linked a blueprint gets that too, and the settings stay when the name goes.
     */
    public function test_teacher_who_changed_settings(): void {
        global $DB;
        [$cm] = $this->prepare();
        $author = $this->getDataGenerator()->create_and_enrol(get_course($cm->course), 'editingteacher');
        $this->setUser($author);
        config::save($cm->id, ['shield' => 1, 'maxattempts' => 3]);
        $DB->insert_record('local_icpro_blueprint', (object) ['contentid' => 1, 'cmid' => $cm->id, 'autosync' => 1,
            'usermodified' => $author->id, 'timecreated' => time()]);
        $this->setAdminUser();

        $this->assertEquals([$cm->context->id], provider::get_contexts_for_userid((int) $author->id)->get_contextids());
        $list = new userlist($cm->context, 'local_icpro');
        provider::get_users_in_context($list);
        $this->assertContains((int) $author->id, $list->get_userids());

        provider::export_user_data(new approved_contextlist($author, 'local_icpro', [$cm->context->id]));
        $path = [get_string('pluginname', 'local_icpro'), get_string('privacy:path:changed', 'local_icpro')];
        $data = writer::with_context($cm->context)->get_data($path);
        $this->assertCount(1, $data->settings);
        $this->assertCount(1, $data->blueprint);

        provider::delete_data_for_user(new approved_contextlist($author, 'local_icpro', [$cm->context->id]));
        $this->assertEquals(0, $DB->get_field('local_icpro_config', 'usermodified', ['cmid' => $cm->id]));
        $this->assertEquals(0, $DB->get_field('local_icpro_blueprint', 'usermodified', ['cmid' => $cm->id]));
        $this->assertSame(3, config::get($cm->id)->maxattempts);
        $this->assertEmpty(provider::get_contexts_for_userid((int) $author->id)->get_contextids());
    }

    /**
     * A course with everything in it, restored as a new course.
     */
    public function test_backup_and_restore(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        [$cm, [$first]] = $this->prepare();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        $item = $generator->bank_item(
            \context_course::instance($cm->course),
            $generator->question_set([$generator->choice('p')]),
            'P'
        );
        \local_icpro\local\pool::choose($cm->id, [$item]);
        \local_icpro\local\remediation::save($cm, (object) ['id' => 0, 'subcontent' => 'q', 'title' => 'A & B', 'content' => 'Help',
            'contentformat' => FORMAT_HTML, 'contentid' => 0, 'minpercent' => 50]);

        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $cm->course,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            get_admin()->id
        );
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $results = $backup->get_results();
        $results['backup_destination']->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($id)
        );
        $backup->destroy();
        $newid = \restore_dbops::create_new_course('New', 'new', get_course($cm->course)->category);
        $restore = new \restore_controller(
            $id,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_SAMESITE,
            get_admin()->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();

        $instances = get_fast_modinfo($newid)->get_instances_of('h5pactivity');
        $new = reset($instances);
        $this->assertSame(1, config::get($new->id)->shield);
        $this->assertCount(1, \local_icpro\local\pool::chosen_ids($new->id));
        $this->assertSame('A & B', \local_icpro\local\remediation::all($new->id)[0]->title);
        $row = $DB->get_record('local_icpro_submission', ['cmid' => $new->id, 'userid' => $first->id], '*', MUST_EXIST);
        $this->assertSame('Leaf of ' . $first->id, $row->response);
        $this->assertEquals(0.8, $row->scaled);
        $this->assertTrue($DB->record_exists('h5pactivity_attempts', ['id' => $row->attemptid, 'h5pactivityid' => $new->instance]));
        $this->assertTrue($DB->record_exists('local_icpro_session', ['id' => $row->sessionid, 'cmid' => $new->id]));
        $this->assertSame(2, $DB->count_records('local_icpro_integrity', ['cmid' => $new->id]));
        $file = get_file_storage()->get_file($new->context->id, 'local_icpro', 'recording', $row->id, '/', 'speech.webm');
        $this->assertSame('sound of ' . $first->id, $file->get_content());
    }

    /**
     * An export is no way to the right answers or to a hidden grade.
     */
    public function test_export_keeps_secrets(): void {
        [$cm, [$first]] = $this->prepare();
        $export = function () use ($cm, $first): string {
            writer::reset();
            provider::export_user_data(new approved_contextlist($first, 'local_icpro', [$cm->context->id]));
            $root = get_string('pluginname', 'local_icpro');
            return json_encode(array_map(fn($name) => writer::with_context($cm->context)->get_data(
                [$root, get_string('privacy:path:' . $name, 'local_icpro')]
            ), ['session', 'submission']));
        };
        config::save($cm->id, ['shield' => 1, 'reveal' => 0]);
        $this->assertStringNotContainsString('solutions', $export());
        $this->assertStringContainsString('Fine', $export());
        \grade_item::fetch(['itemmodule' => 'h5pactivity', 'iteminstance' => $cm->instance])->set_hidden(1);
        $data = $export();
        foreach (['Fine', 'scaled', 'raw'] as $word) {
            $this->assertStringNotContainsString($word, $data);
        }
    }

    /**
     * A backup from another site: numbers of the content bank there are not the numbers here.
     */
    public function test_restore_from_another_site(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        [$cm] = $this->prepare();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
        // The content is in the category, so it is not part of the backup.
        $bank = \context_coursecat::instance(get_course($cm->course)->category);
        $item = $generator->bank_item($bank, $generator->question_set([$generator->choice('p')]), 'Secret exam');
        \local_icpro\local\pool::choose($cm->id, [$item]);
        config::save($cm->id, ['poolcontextid' => $bank->id]);
        \local_icpro\local\remediation::save($cm, (object) ['id' => 0, 'subcontent' => '', 'title' => 'p<0.05', 'content' => 'Help',
            'contentformat' => FORMAT_HTML, 'contentid' => $item, 'minpercent' => 50]);
        \local_icpro\studio\blueprints::link($item, $cm->id, true, false);
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $cm->course,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            get_admin()->id
        );
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $backup->get_results()['backup_destination']->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($id)
        );
        $backup->destroy();
        $CFG->siteidentifier = 'another site';
        $newid = \restore_dbops::create_new_course('New', 'new', get_course($cm->course)->category);
        $restore = new \restore_controller(
            $id,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            get_admin()->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertFalse($restore->is_samesite());
        $restore->execute_precheck();
        $restore->execute_plan();
        $restore->destroy();
        $instances = get_fast_modinfo($newid)->get_instances_of('h5pactivity');
        $new = reset($instances);
        $this->assertSame([1, 0], [config::get($new->id)->shield, (int) config::get($new->id)->poolcontextid]);
        $this->assertSame([], \local_icpro\local\pool::chosen_ids($new->id));
        $this->assertFalse($DB->record_exists('local_icpro_blueprint', ['cmid' => $new->id]));
        $help = \local_icpro\local\remediation::all($new->id)[0];
        $this->assertSame(['p<0.05', 0], [$help->title, (int) $help->contentid]);
    }
}
