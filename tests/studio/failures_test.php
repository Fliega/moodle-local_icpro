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

namespace local_icpro\studio;

/**
 * Models, web pages and files that do not give what was expected. No request leaves the computer.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_icpro\studio\ai_client
 * @covers \local_icpro\studio\ai_builder
 * @covers \local_icpro\studio\material
 * @covers \local_icpro\studio\wcag_fixer
 * @covers \local_icpro\studio\package_store
 * @covers \local_icpro\task\build_content
 */
final class failures_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    /** @var \local_icpro_generator Generator of the plugin. */
    private \local_icpro_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('local_icpro');
    }

    /**
     * Set up a model that only exists here.
     */
    private function model(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        foreach (
            ['aienabled' => 1, 'aiurl' => 'https://ai.example.com/v1', 'aimodel' => 'm', 'aikey' => 'very-secret',
                'aiaudiomodel' => 'w', 'aidaily' => 20] as $name => $value
        ) {
            set_config($name, $value, 'local_icpro');
        }
    }

    /**
     * Answer of the model.
     *
     * @param string $text
     */
    private function answers(string $text): void {
        \curl::mock_response(json_encode(['choices' => [['message' => ['content' => $text]]]]));
    }

    /**
     * Code of the error that a call ends with.
     *
     * @param callable $call
     * @return string Empty without an error.
     */
    private function refusal(callable $call): string {
        try {
            $call();
        } catch (\moodle_exception $e) {
            $this->assertStringNotContainsString('very-secret', $e->getMessage() . $e->debuginfo);
            return $e->errorcode;
        }
        return '';
    }

    /**
     * Answers that are no answers, and a service that cannot be reached. The key never gets into a message.
     */
    public function test_model(): void {
        $this->model();
        $ask = fn() => (new ai_client())->ask('Task', 'Material');
        foreach (['I cannot do that.', '[1, 2]', '{"a": '] as $text) {
            $this->answers($text);
            $this->assertSame('error_aianswer', $this->refusal($ask), $text);
        }
        foreach (['<html>Bad gateway</html>', '{"error": "x"}', ''] as $body) {
            \curl::mock_response($body);
            $this->assertSame('error_aianswer', $this->refusal($ask), $body);
        }
        // Moodle blocks addresses of the own computer before a connection is made.
        set_config('curlsecurityblockedhosts', '127.0.0.1');
        set_config('aiurl', 'http://127.0.0.1/v1', 'local_icpro');
        $this->assertSame('error_aiservice', $this->refusal($ask));
        $this->assertDebuggingCalled();
        set_config('aienabled', 0, 'local_icpro');
        $this->assertSame('error_aidisabled', $this->refusal($ask));
    }

    /**
     * A job in the background tells the teacher why there is nothing, and is not repeated, because each try costs money.
     */
    public function test_failed_job(): void {
        global $DB;
        $this->model();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $context = \context_course::instance($this->course->id);
        $data = (object) ['title' => 'Cells & <b>p<0.05</b>', 'material' => str_repeat('A cell. ', 20), 'questions' => 1,
            'cards' => 0, 'language' => ''];
        ai_builder::queue($context, $data);
        $this->answers('No idea.');
        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(\local_icpro\task\build_content::class);
        ob_end_clean();
        [$message] = $sink->get_messages();
        $this->assertStringContainsString('Cells & <b>p<0.05</b>', $message->fullmessage);
        $this->assertStringContainsString('Cells &amp; &lt;b&gt;p&lt;0.05', $message->fullmessagehtml);
        $this->assertSame(0, $DB->count_records('contentbank_content'));
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'local_icpro']));

        // The teacher has left the course before the job begins: no request, no content, no message.
        ai_builder::queue($context, $data);
        $this->getDataGenerator()->enrol_user($teacher->id, $this->course->id, 'student');
        role_unassign_all(['userid' => $teacher->id, 'contextid' => $context->id]);
        $sink->clear();
        ob_start();
        $this->runAdhocTasks(\local_icpro\task\build_content::class);
        $this->assertStringContainsString('no right', ob_get_clean());
        $this->assertSame([], $sink->get_messages());
        $this->assertSame(0, $DB->count_records('contentbank_content'));
    }

    /**
     * Drafts for pictures and films: what the model says is a proposal, in text.
     */
    public function test_drafts(): void {
        $this->model();
        $video = ['sources' => [['path' => 'videos/a.mp4']]];
        $params = $this->generator->question_set([
            $this->generator->part('H5P.Image', ['file' => ['path' => 'images/leaf.png'], 'alt' => ''], 'i', 'Leaf'),
            $this->generator->part('H5P.Image', ['file' => ['path' => 'images/gone.png'], 'alt' => ''], 'g', 'Missing'),
            $this->generator->part('H5P.Video', $video, 'v', 'Film'),
        ]);
        $draft = file_get_unused_draft_itemid();
        $path = $this->generator->package($params, 'H5P.QuestionSet', [
            'images/leaf.png' => base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
            ),
            'videos/a.mp4' => 'film',
        ]);
        get_file_storage()->create_file_from_pathname(['contextid' => \context_user::instance(get_admin()->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/', 'filename' => 'a.h5p'], $path);
        $activity = $this->getDataGenerator()->create_module(
            'h5pactivity',
            ['course' => $this->course->id, 'packagefile' => $draft]
        );
        // The last response is the first one that is given back.
        \curl::mock_response("WEBVTT\n\n00:00.000 --> 00:01.000\nA leaf");
        $this->answers('{"alt": "' . str_repeat('A leaf. ', 60) . '"}');
        $drafts = wcag_fixer::suggest('a' . $activity->cmid);
        $this->assertCount(1, $drafts['alts']);
        $this->assertSame(250, \core_text::strlen(reset($drafts['alts'])));
        $this->assertStringStartsWith('WEBVTT', reset($drafts['captions']));
        // Nothing was changed.
        $file = package_store::file('a' . $activity->cmid);
        $this->assertCount(3, wcag_fixer::check(\local_icpro\local\package::read($file)->params, 'H5P.QuestionSet'));
    }

    /**
     * File of a teacher.
     *
     * @param string $name
     * @param string $content
     * @return \stored_file
     */
    private function file(string $name, string $content): \stored_file {
        return get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_icpro', 'filearea' => 'unittest', 'itemid' => 0, 'filepath' => '/',
            'filename' => $name], $content);
    }

    /**
     * Word and PowerPoint files are read in order, broken ones are refused.
     */
    public function test_office_files(): void {
        $slides = [];
        foreach ([10 => 'tenth', 2 => 'second', 1 => 'first'] as $number => $word) {
            $slides["ppt/slides/slide$number.xml"] = "<a:p><a:t>The $word slide says p&lt;0.05 &amp; more.</a:t></a:p>";
        }
        $zip = new \ZipArchive();
        $path = make_request_directory() . '/a.zip';
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($slides + ['ppt/notesSlides/notesSlide1.xml' => '<a:p>Private note</a:p>'] as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        $text = material::from_file($this->file('talk.PPTX', file_get_contents($path)));
        $this->assertMatchesRegularExpression('/first slide says p<0\.05 & more.*second.*tenth/s', $text);
        $this->assertStringNotContainsString('Private', $text);
        $this->assertSame('error_material', $this->refusal(fn() => material::from_file($this->file('a.docx', 'no zip'))));
        $this->assertSame('error_materialshort', $this->refusal(
            fn() => material::from_file($this->file('b.docx', file_get_contents($path)))
        ));
        $long = material::from_file($this->file('long.txt', str_repeat("ä \xff", 200000)));
        $this->assertSame(material::MAXLENGTH, \core_text::strlen($long));
    }

    /**
     * Only web addresses are read, and none inside of the own network.
     */
    public function test_addresses(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        set_config('curlsecurityblockedhosts', "127.0.0.1\nlocalhost");
        $this->assertSame('error_material', $this->refusal(fn() => material::from_url('file:///etc/passwd')));
        $this->assertSame('error_url', $this->refusal(fn() => material::from_url('http://127.0.0.1/secret')));
        $this->assertSame('error_url', $this->refusal(fn() => material::from_url('http://localhost/secret')));
        $this->assertDebuggingCalledCount(2);
    }
}
