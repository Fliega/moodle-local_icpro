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
 * Servers whose certificate nobody vouches for. All of them run on this computer.
 *
 * @package    local_icpro
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_icpro\studio\ai_client
 * @covers     \local_icpro\studio\material
 */
final class certificate_test extends \advanced_testcase {
    /** @var resource|null The server. */
    private $process = null;
    /** @var array Its input and output. */
    private array $pipes = [];

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/filelib.php');
        // Moodle blocks addresses of the own computer unless an administrator allows them.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    #[\Override]
    protected function tearDown(): void {
        global $CFG;
        @unlink("$CFG->dataroot/moodleorgca.crt");
        if ($this->process) {
            array_map('fclose', $this->pipes);
            proc_close($this->process);
            $this->process = null;
        }
        parent::tearDown();
    }

    /**
     * Start a server with a certificate that it has signed itself.
     *
     * @param string $answer What it answers. PORT stands for its port.
     * @return string Host and port.
     */
    private function start(string $answer): string {
        $file = $this->certificate_file();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 2), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($file, $certificate . $private);
        $command = [PHP_BINARY, __DIR__ . '/../fixtures/stub_server.php', $file, $answer];
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $this->pipes);
        return '127.0.0.1:' . trim(fgets($this->pipes[1]));
    }

    /**
     * File with the certificate of the server.
     *
     * @return string
     */
    private function certificate_file(): string {
        return make_temp_directory('local_icpro') . '/server.pem';
    }

    /**
     * Make the certificate known to Moodle, which looks for more authorities in this file.
     */
    private function trust(): void {
        global $CFG;
        copy($this->certificate_file(), "$CFG->dataroot/moodleorgca.crt");
    }

    /**
     * The key and the material go only to a model with a certificate that the server trusts.
     */
    public function test_model(): void {
        $host = $this->start('{"choices": [{"message": {"content": "{\\"title\\": \\"Leaf\\"}"}}]}');
        foreach (['aienabled' => 1, 'aiurl' => "https://$host/v1", 'aimodel' => 'm', 'aikey' => 'very-secret'] as $name => $value) {
            set_config($name, $value, 'local_icpro');
        }
        try {
            (new ai_client())->ask('Task', 'Material');
            $this->fail('The certificate was not checked.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_aiservice', $e->errorcode);
            $this->assertStringContainsString('certificate', $e->getMessage());
        }
        $this->trust();
        $this->assertSame('Leaf', (new ai_client())->ask('Task', 'Material')->title);
    }

    /**
     * A page is no material if somebody else may have written it. The teacher reads what to do instead.
     */
    public function test_web_page(): void {
        $text = str_repeat('Leaves turn light into sugar. ', 5);
        $url = 'https://' . $this->start("<p>$text</p>") . '/leaf.html';
        try {
            material::from_url($url);
            $this->fail('The certificate was not checked.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_urlcertificate', $e->errorcode);
        }
        $this->trust();
        $this->assertSame(trim($text), material::from_url($url));
    }
}
