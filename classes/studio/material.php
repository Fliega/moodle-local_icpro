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
 * Turns a file or a web page into plain text.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class material {
    /** @var int Longest text that goes to the model, in characters: about 40 pages. */
    public const MAXLENGTH = 120000;

    /** @var int Unpacked text of an office file, in bytes. */
    private const MAXTEXT = 52428800;

    /** @var int Largest web page, in bytes. */
    private const MAXPAGE = 5242880;

    /** @var string[] File types. */
    public const TYPES = ['.pdf', '.docx', '.pptx', '.txt', '.md', '.vtt', '.srt', '.html'];

    /**
     * Text of a file.
     *
     * @param \stored_file $file
     * @return string
     */
    public static function from_file(\stored_file $file): string {
        $extension = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        $text = match ($extension) {
            'pdf' => self::from_pdf($file),
            'docx' => self::from_office($file, '~^word/document\.xml$~'),
            'pptx' => self::from_office($file, '~^ppt/slides/slide\d+\.xml$~'),
            'html' => self::from_html($file->get_content()),
            'vtt', 'srt' => preg_replace('/^(WEBVTT.*|\d+|[\d:.,]+ --> .*)$/m', '', $file->get_content()),
            default => $file->get_content(),
        };
        return self::tidy($text);
    }

    /**
     * Text of a PDF, with the program of the server if it has one.
     *
     * @param \stored_file $file
     * @return string
     */
    private static function from_pdf(\stored_file $file): string {
        $program = (string) get_config('local_icpro', 'pdftotext');
        if ($program !== '' && is_executable($program)) {
            $path = make_request_directory() . '/file.pdf';
            $file->copy_content_to($path);
            exec(escapeshellarg($program) . ' -enc UTF-8 ' . escapeshellarg($path)
                . ' ' . escapeshellarg($path . '.txt'), $out, $code);
            if ($code === 0 && is_readable($path . '.txt')) {
                return file_get_contents($path . '.txt');
            }
        }
        return (new pdf_text($file->get_content()))->text();
    }

    /**
     * Text of a file of an office program.
     *
     * @param \stored_file $file
     * @param string $pattern Names of the parts with text.
     * @return string
     */
    private static function from_office(\stored_file $file, string $pattern): string {
        $path = make_request_directory() . '/file.zip';
        $file->copy_content_to($path);
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \moodle_exception('error_material', 'local_icpro');
        }
        $parts = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (preg_match($pattern, $stat['name']) && ($total += $stat['size']) < self::MAXTEXT) {
                $xml = preg_replace('~</(?:w|a):p>~', "\n", $zip->getFromIndex($i));
                $parts[$stat['name']] = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }
        $zip->close();
        ksort($parts, SORT_NATURAL);
        return implode("\n\n", $parts);
    }

    /**
     * Text of a web page.
     *
     * @param string $url
     * @return string
     */
    public static function from_url(string $url): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        if (!preg_match('~^https?://~i', $url)) {
            throw new \moodle_exception('error_material', 'local_icpro');
        }
        // The class of Moodle refuses addresses inside of the own network, also after a redirect.
        $curl = new \curl();
        $page = $curl->get($url, [], [
            'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_MAXREDIRS' => 3,
            'CURLOPT_MAXFILESIZE' => self::MAXPAGE,
            // Moodle does not check certificates by itself. Somebody in between could put other text into the questions.
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ]);
        if ($curl->get_errno() === CURLE_SSL_CACERT) {
            throw new \moodle_exception('error_urlcertificate', 'local_icpro');
        }
        $info = $curl->get_info();
        if (
            $curl->get_errno() || (int) ($info['http_code'] ?? 0) !== 200 || strlen($page) > self::MAXPAGE
                || !str_contains((string) ($info['content_type'] ?? ''), 'text/')
        ) {
            throw new \moodle_exception('error_url', 'local_icpro');
        }
        return self::tidy(self::from_html($page));
    }

    /**
     * Text of HTML without menus and scripts.
     *
     * @param string $html
     * @return string
     */
    private static function from_html(string $html): string {
        foreach (['script', 'style', 'nav', 'header', 'footer', 'aside', 'noscript', 'svg'] as $tag) {
            $html = preg_replace("~<$tag\\b[^>]*>.*?</$tag>~is", ' ', $html) ?? $html;
        }
        return html_to_text($html, 0, false);
    }

    /**
     * Clean text of limited length.
     *
     * @param string $text
     * @return string
     */
    private static function tidy(string $text): string {
        $text = fix_utf8($text);
        $text = preg_replace(['/[^\S\n]+/u', '/\n\s*\n+/'], [' ', "\n\n"], $text) ?? '';
        $text = \core_text::substr(trim($text), 0, self::MAXLENGTH);
        if (\core_text::strlen($text) < 100) {
            throw new \moodle_exception('error_materialshort', 'local_icpro');
        }
        return $text;
    }
}
