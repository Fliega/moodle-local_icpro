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
 * Reads the text of simple PDF files without other programs.
 *
 * Works for files whose text is stored as text, as office programs and LaTeX write them. Scanned pages hold only pictures.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_text {
    /** @var int Largest unpacked stream, in bytes. */
    private const MAXSTREAM = 20971520;

    /** @var string[] Source of the objects by number. */
    private array $objects = [];

    /** @var array[] Characters by code, for each font object. */
    private array $maps = [];

    /**
     * Constructor.
     *
     * @param string $source Content of the file.
     */
    public function __construct(string $source) {
        $this->find_objects($source);
        foreach ($this->objects as $object) {
            if (str_contains(substr($object, 0, 2000), '/ObjStm')) {
                $this->unpack_objects($object);
            }
        }
    }

    /**
     * Collect the objects of the file.
     *
     * @param string $source
     */
    private function find_objects(string $source): void {
        preg_match_all('/(?:^|[\r\n\s])(\d+)\s+\d+\s+obj\b/', $source, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $index => [$text, $offset]) {
            $start = $offset + strlen($text);
            $end = strpos($source, 'endobj', $start);
            if ($end !== false) {
                $this->objects[(int) $matches[1][$index][0]] = substr($source, $start, $end - $start);
            }
        }
    }

    /**
     * Collect objects that are stored inside of another one.
     *
     * @param string $object
     */
    private function unpack_objects(string $object): void {
        $data = $this->stream($object);
        if (!preg_match('~/First\s+(\d+)~', $object, $first) || $data === '') {
            return;
        }
        $numbers = preg_split('/\s+/', trim(substr($data, 0, (int) $first[1])));
        for ($i = 0; $i + 1 < count($numbers); $i += 2) {
            $from = (int) $first[1] + (int) $numbers[$i + 1];
            $to = isset($numbers[$i + 3]) ? (int) $first[1] + (int) $numbers[$i + 3] : strlen($data);
            $this->objects[(int) $numbers[$i]] ??= substr($data, $from, max(0, $to - $from));
        }
    }

    /**
     * Unpacked stream of an object.
     *
     * @param string $object
     * @return string
     */
    private function stream(string $object): string {
        $start = strpos($object, 'stream');
        if ($start === false) {
            return '';
        }
        $head = substr($object, 0, $start);
        $data = preg_replace('/^\r?\n/', '', substr($object, $start + 6), 1);
        $end = strrpos($data, 'endstream');
        $data = $end === false ? $data : substr($data, 0, $end);
        if (str_contains($head, '/FlateDecode')) {
            $plain = @gzuncompress($data, self::MAXSTREAM);
            return $plain === false ? (string) @gzuncompress(rtrim($data, "\r\n"), self::MAXSTREAM) : $plain;
        }
        return str_contains($head, '/Filter') ? '' : $data;
    }

    /**
     * Text of all pages.
     *
     * @return string
     */
    public function text(): string {
        $pages = [];
        foreach ($this->objects as $object) {
            if (!preg_match('~/Type\s*/Page\b(?!s)~', $object)) {
                continue;
            }
            $fonts = $this->fonts_of($object);
            $text = '';
            if (preg_match('~/Contents\s*(\[[^\]]*\]|\d+\s+\d+\s+R)~', $object, $match)) {
                preg_match_all('/(\d+)\s+\d+\s+R/', $match[1], $numbers);
                $content = '';
                foreach ($numbers[1] as $number) {
                    $content .= $this->stream($this->objects[(int) $number] ?? '') . "\n";
                }
                $text = $this->read($content, $fonts);
            }
            $pages[] = $text;
        }
        return implode("\n\n", $pages);
    }

    /**
     * Fonts a page uses.
     *
     * @param string $page
     * @return int[] Number of the font object by name.
     */
    private function fonts_of(string $page): array {
        $source = $page;
        // Pages may take their resources from an object of its own or from the page tree above.
        for ($i = 0; $i < 10 && !preg_match('~/Resources~', $source); $i++) {
            $source = preg_match('~/Parent\s+(\d+)~', $source, $match) ? ($this->objects[(int) $match[1]] ?? '') : '';
        }
        if (preg_match('~/Resources\s+(\d+)\s+\d+\s+R~', $source, $match)) {
            $source = $this->objects[(int) $match[1]] ?? '';
        }
        if (preg_match('~/Font\s+(\d+)\s+\d+\s+R~', $source, $match)) {
            $source = '/Font ' . ($this->objects[(int) $match[1]] ?? '');
        }
        $fonts = [];
        if (preg_match('~/Font\s*<<(.*?)>>~s', $source, $match)) {
            preg_match_all('~/([^\s/<>\[\]()]+)\s+(\d+)\s+\d+\s+R~', $match[1], $matches, PREG_SET_ORDER);
            foreach ($matches as [, $name, $number]) {
                $fonts[$name] = (int) $number;
            }
        }
        return $fonts;
    }

    /**
     * Characters of a font by code.
     *
     * @param int $number
     * @return array With the keys map and wide (two bytes for one character).
     */
    private function map(int $number): array {
        if (!isset($this->maps[$number])) {
            $font = $this->objects[$number] ?? '';
            $map = [];
            if (preg_match('~/ToUnicode\s+(\d+)~', $font, $match)) {
                $map = $this->read_map($this->stream($this->objects[(int) $match[1]] ?? ''));
            }
            $this->maps[$number] = ['map' => $map, 'wide' => str_contains($font, '/Type0')];
        }
        return $this->maps[$number];
    }

    /**
     * Read a table of characters.
     *
     * @param string $source
     * @return string[]
     */
    private function read_map(string $source): array {
        $map = [];
        preg_match_all('/beginbfchar(.*?)endbfchar/s', $source, $blocks);
        foreach ($blocks[1] as $block) {
            preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f\s]+)>/i', $block, $pairs, PREG_SET_ORDER);
            foreach ($pairs as [, $code, $text]) {
                $map[hexdec($code)] = self::utf16($text);
            }
        }
        preg_match_all('/beginbfrange(.*?)endbfrange/s', $source, $blocks);
        foreach ($blocks[1] as $block) {
            preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f]+)>\s*(<([0-9a-f]+)>|\[(.*?)\])/is', $block, $ranges, PREG_SET_ORDER);
            foreach ($ranges as $range) {
                $from = hexdec($range[1]);
                $to = min(hexdec($range[2]), $from + 65535);
                preg_match_all('/<([0-9a-f]+)>/i', $range[5] ?? '', $list);
                for ($code = $from; $code <= $to; $code++) {
                    $map[$code] = ($range[4] ?? '') !== ''
                        ? self::utf16(str_pad(dechex(hexdec($range[4]) + $code - $from), strlen($range[4]), '0', STR_PAD_LEFT))
                        : self::utf16($list[1][$code - $from] ?? '');
                }
            }
        }
        return $map;
    }

    /**
     * Text from hexadecimal UTF-16.
     *
     * @param string $hex
     * @return string
     */
    private static function utf16(string $hex): string {
        $hex = preg_replace('/\s+/', '', $hex);
        return strlen($hex) % 4 ? '' : (string) mb_convert_encoding(hex2bin($hex), 'UTF-8', 'UTF-16BE');
    }

    /**
     * Text in the drawing instructions of a page.
     *
     * @param string $content
     * @param int[] $fonts
     * @return string
     */
    private function read(string $content, array $fonts): string {
        $pattern = '~/([^\s/<>\[\]()]+)\s+[\d.]+\s+Tf|\[((?:\((?:\\\\.|[^\\\\()])*\)|<[0-9a-f\s]*>|[^\]()<>])*)\]\s*TJ'
            . '|(\((?:\\\\.|[^\\\\()])*\)|<[0-9a-f\s]*>)\s*(?:Tj|\'|")|(-?[\d.]+)\s+(-?[\d.]+)\s+T[dD]|T\*|\bET\b|\bTm\b~is';
        $text = '';
        $font = ['map' => [], 'wide' => false];
        preg_match_all($pattern, $content, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            if ($match[1] !== null) {
                $font = $this->map($fonts[$match[1]] ?? 0);
            } else if ($match[2] !== null) {
                preg_match_all('~\((?:\\\\.|[^\\\\()])*\)|<[0-9a-f\s]*>|-?[\d.]+~is', $match[2], $parts);
                foreach ($parts[0] as $part) {
                    // A wide gap stands for a blank.
                    $text .= is_numeric($part) ? ((float) $part < -180 ? ' ' : '') : $this->decode($part, $font);
                }
            } else if ($match[3] !== null) {
                $text .= $this->decode($match[3], $font);
            } else {
                $text .= $match[5] !== null && (float) $match[5] == 0.0 ? ' ' : "\n";
            }
        }
        return preg_replace(['/ {2,}/', "/\n{2,}/"], [' ', "\n"], $text);
    }

    /**
     * Text of one string.
     *
     * @param string $token
     * @param array $font
     * @return string
     */
    private function decode(string $token, array $font): string {
        if ($token[0] === '<') {
            $hex = preg_replace('/[^0-9a-f]/i', '', $token);
            $bytes = hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
        } else {
            $bytes = preg_replace_callback('/\\\\([0-7]{1,3}|\r?\n|.)/s', fn($match) => match (true) {
                ctype_digit($match[1]) => chr(octdec($match[1]) & 255),
                trim($match[1]) === '' => '',
                default => strtr($match[1], ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => '', 'f' => '']),
            }, substr($token, 1, -1));
        }
        if (!$font['map'] && !$font['wide']) {
            return (string) mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        $text = '';
        foreach (str_split($bytes, $font['wide'] ? 2 : 1) as $char) {
            $code = (int) hexdec(bin2hex($char));
            $text .= $font['map'][$code] ?? ($font['wide'] ? '' : mb_convert_encoding($char, 'UTF-8', 'Windows-1252'));
        }
        return $text;
    }
}
