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

use local_icpro\local\package;
use local_icpro\output\brand;
use local_icpro\shield\content_tree;

/**
 * Finds and repairs barriers in H5P packages: pictures without a description, weak contrast and videos without captions.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wcag_fixer {
    /** @var int Pictures and recordings in one request to the model. */
    private const SUGGESTIONS = 20;

    /** @var float Contrast that WCAG 2.2 AA asks for in normal text. */
    private const CONTRAST = 4.5;

    /** @var int Largest recording the service takes, in bytes. */
    private const MAXRECORDING = 26214400;

    /** @var string[] Problems by kind. */
    public const KINDS = ['alt', 'contrast', 'captions'];

    /**
     * Problems of a package.
     *
     * @param \stdClass $params
     * @param string $library
     * @return \stdClass[] With id, kind, text, path (of a file) and the object that has to change (target).
     */
    public static function check(\stdClass $params, string $library): array {
        $problems = [];
        foreach (content_tree::nodes($params, $library) as $index => $node) {
            $place = $node->title !== '' ? $node->title : str_replace('H5P.', '', $node->library);
            if ($node->library === 'H5P.Image' && !self::has_description($node->params)) {
                $problems[] = self::problem("$index-alt", 'alt', $place, $node->params, (string) ($node->params->file->path ?? ''));
            }
            $video = self::video_of($node);
            if ($video) {
                $problems[] = self::problem("$index-captions", 'captions', $place, $node->params, $video);
            }
            $weak = 0;
            content_tree::map_strings($node->params, function (string $text) use (&$weak): string {
                $weak += self::repair_contrast($text)[1];
                return $text;
            });
            if ($weak) {
                $problems[] = self::problem("$index-contrast", 'contrast', $place, $node->params, '');
            }
            $pictures = 0;
            content_tree::map_strings($node->params, function (string $text) use (&$pictures): string {
                $pictures += preg_match_all('/<img\b(?![^>]*\balt\s*=)[^>]*>/i', $text);
                return $text;
            });
            if ($pictures) {
                $problems[] = self::problem("$index-img", 'alt', $place, $node->params, '');
            }
        }
        return $problems;
    }

    /**
     * One problem.
     *
     * @param string $id
     * @param string $kind
     * @param string $text
     * @param \stdClass $target
     * @param string $path
     * @return \stdClass
     */
    private static function problem(string $id, string $kind, string $text, \stdClass $target, string $path): \stdClass {
        return (object) ['id' => $id, 'kind' => $kind, 'text' => $text, 'target' => $target, 'path' => $path];
    }

    /**
     * Whether a picture has a description or is marked as decoration.
     *
     * @param \stdClass $params
     * @return bool
     */
    private static function has_description(\stdClass $params): bool {
        return !empty($params->decorative) || trim((string) ($params->alt ?? '')) !== '' || empty($params->file->path);
    }

    /**
     * File of a video without captions.
     *
     * @param \stdClass $node
     * @return string Path or address, empty when there is nothing to do.
     */
    private static function video_of(\stdClass $node): string {
        if ($node->library === 'H5P.Video') {
            $tracks = $node->params->a11y ?? [];
            $source = $node->params->sources[0]->path ?? '';
        } else if ($node->library === 'H5P.InteractiveVideo') {
            $video = $node->params->interactiveVideo->video ?? new \stdClass();
            $tracks = $video->textTracks->videoTrack ?? [];
            $source = $video->files[0]->path ?? '';
        } else {
            return '';
        }
        foreach (is_array($tracks) ? $tracks : [] as $track) {
            if (!empty($track->track->path)) {
                return '';
            }
        }
        return (string) $source;
    }

    /**
     * Darken or lighten text colours that are hard to read.
     *
     * Only colours in the style of the element itself are known. Without a colour behind the text, white is assumed, as H5P
     * shows texts on white.
     *
     * @param string $html
     * @return array New HTML and the number of changes.
     */
    public static function repair_contrast(string $html): array {
        $changes = 0;
        $html = preg_replace_callback('/\bstyle\s*=\s*"([^"]*)"/i', function (array $match) use (&$changes): string {
            $style = $match[1];
            if (!preg_match('/(?<![-\w])color\s*:\s*([^;"]+)/i', $style, $front, PREG_OFFSET_CAPTURE)) {
                return $match[0];
            }
            $color = self::color($front[1][0]);
            $back = preg_match('/background(?:-color)?\s*:\s*([^;"]+)/i', $style, $behind) ? self::color($behind[1]) : '#ffffff';
            if (!$color || !$back || brand::contrast($color, $back) >= self::CONTRAST) {
                return $match[0];
            }
            $changes++;
            $better = self::readable($color, $back);
            return 'style="' . substr_replace($style, $better, $front[1][1], strlen($front[1][0])) . '"';
        }, $html) ?? $html;
        return [$html, $changes];
    }

    /**
     * Nearest shade that can be read.
     *
     * @param string $color
     * @param string $back
     * @return string
     */
    private static function readable(string $color, string $back): string {
        $goal = brand::text_color($back);
        for ($share = 0.05; $share < 1; $share += 0.05) {
            $mixed = self::mix($color, $goal, $share);
            if (brand::contrast($mixed, $back) >= self::CONTRAST) {
                return $mixed;
            }
        }
        return $goal;
    }

    /**
     * Mix two colours.
     *
     * @param string $first
     * @param string $second
     * @param float $share Of the second colour.
     * @return string
     */
    private static function mix(string $first, string $second, float $share): string {
        $a = array_map('hexdec', str_split(ltrim($first, '#'), 2));
        $b = array_map('hexdec', str_split(ltrim($second, '#'), 2));
        return vsprintf('#%02x%02x%02x', array_map(fn($x, $y) => (int) round($x + ($y - $x) * $share), $a, $b));
    }

    /**
     * Colour as six digits.
     *
     * @param string $value As in CSS.
     * @return string|null Null for a form that is not known.
     */
    private static function color(string $value): ?string {
        $value = strtolower(trim($value));
        $names = ['white' => '#ffffff', 'black' => '#000000', 'red' => '#ff0000', 'yellow' => '#ffff00', 'lime' => '#00ff00',
            'gray' => '#808080', 'grey' => '#808080', 'silver' => '#c0c0c0', 'orange' => '#ffa500', 'aqua' => '#00ffff',
            'cyan' => '#00ffff', 'pink' => '#ffc0cb', 'blue' => '#0000ff', 'green' => '#008000', 'lightgray' => '#d3d3d3'];
        if (isset($names[$value])) {
            return $names[$value];
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            return "#$m[1]$m[1]$m[2]$m[2]$m[3]$m[3]";
        }
        if (preg_match('/^#[0-9a-f]{6}$/', $value)) {
            return $value;
        }
        if (preg_match('/^rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/', $value, $m)) {
            return vsprintf('#%02x%02x%02x', array_map(fn($part) => min(255, (int) $part), array_slice($m, 1)));
        }
        if (preg_match('/^hsl\(\s*([\d.]+)(?:deg)?\s*,\s*([\d.]+)%\s*,\s*([\d.]+)%\s*\)$/', $value, $m)) {
            return self::from_hsl((float) $m[1], (float) $m[2] / 100, (float) $m[3] / 100);
        }
        return null;
    }

    /**
     * Colour from hue, saturation and lightness, as the editor of H5P stores it.
     *
     * @param float $hue
     * @param float $saturation
     * @param float $lightness
     * @return string
     */
    private static function from_hsl(float $hue, float $saturation, float $lightness): string {
        $amount = $saturation * min($lightness, 1 - $lightness);
        $part = function (int $n) use ($hue, $lightness, $amount): int {
            $k = fmod($n + $hue / 30, 12);
            return (int) round(255 * min(1, max(0, $lightness - $amount * max(-1, min($k - 3, 9 - $k, 1)))));
        };
        return vsprintf('#%02x%02x%02x', [$part(0), $part(8), $part(4)]);
    }

    /**
     * Repair a package.
     *
     * @param string $key Key of the package store.
     * @param string[] $alts Descriptions by id of the problem.
     * @param string[] $captions WebVTT by id of the problem.
     * @param bool $contrast Whether colours are repaired.
     * @param string $language Code of the language of the captions.
     * @return int Number of repaired problems.
     */
    public static function repair(string $key, array $alts, array $captions, bool $contrast, string $language): int {
        $file = package_store::file($key);
        $content = package::read($file);
        $done = 0;
        $extra = [];
        foreach (self::check($content->params, $content->library) as $problem) {
            if ($problem->kind === 'contrast' && $contrast) {
                content_tree::map_strings($problem->target, fn(string $text): string => self::repair_contrast($text)[0]);
                $done++;
            } else if ($problem->kind === 'alt' && trim($alts[$problem->id] ?? '') !== '') {
                self::describe($problem, trim($alts[$problem->id]));
                $done++;
            } else if ($problem->kind === 'captions' && self::is_captions($captions[$problem->id] ?? '')) {
                $name = 'files/captions-' . substr(sha1($problem->id . $captions[$problem->id]), 0, 10) . '.vtt';
                $path = make_request_directory() . '/captions.vtt';
                file_put_contents($path, $captions[$problem->id]);
                $extra[$name] = $path;
                self::add_track($problem->target, $name, $language);
                $done++;
            }
        }
        if ($done) {
            package_store::replace($key, package::rewrite($file, $content->params, $extra));
        }
        return $done;
    }

    /**
     * Whether a text is a file with captions.
     *
     * @param string $text
     * @return bool
     */
    public static function is_captions(string $text): bool {
        return str_starts_with(ltrim($text, "\xEF\xBB\xBF \r\n\t"), 'WEBVTT')
            && str_contains($text, '-->') && strlen($text) < 2097152;
    }

    /**
     * Store the description of a picture.
     *
     * @param \stdClass $problem
     * @param string $text
     */
    private static function describe(\stdClass $problem, string $text): void {
        if ($problem->path !== '') {
            $problem->target->alt = $text;
            return;
        }
        content_tree::map_strings($problem->target, fn(string $html): string => preg_replace(
            '/<img\b(?![^>]*\balt\s*=)/i',
            '<img alt="' . str_replace(['\\', '$'], ['\\\\', '\\$'], s($text)) . '"',
            $html
        ));
    }

    /**
     * Add a track with captions to a video.
     *
     * @param \stdClass $params
     * @param string $path
     * @param string $language
     */
    private static function add_track(\stdClass $params, string $path, string $language): void {
        $track = (object) ['label' => get_string('captions', 'local_icpro'), 'kind' => 'captions', 'srcLang' => $language,
            'track' => (object) ['path' => $path, 'mime' => 'text/vtt', 'copyright' => (object) ['license' => 'U']]];
        if (isset($params->interactiveVideo)) {
            $params->interactiveVideo->video->textTracks ??= new \stdClass();
            $params->interactiveVideo->video->textTracks->videoTrack = [$track];
        } else {
            $params->a11y = [$track];
        }
    }

    /**
     * Drafts of the model for the problems of a package.
     *
     * @param string $key
     * @return array[] Texts by id, under "alts" and "captions".
     */
    public static function suggest(string $key): array {
        $file = package_store::file($key);
        $content = package::read($file);
        $client = new ai_client();
        $drafts = ['alts' => [], 'captions' => []];
        ai_builder::count_job();
        $problems = array_filter(self::check($content->params, $content->library), fn($problem) => $problem->path !== '');
        foreach (array_slice($problems, 0, self::SUGGESTIONS) as $problem) {
            $media = self::media($file, $problem->path);
            if (!$media) {
                continue;
            }
            if ($problem->kind === 'alt' && str_starts_with((string) $media->get_mimetype(), 'image/')) {
                $answer = $client->ask(
                    'Describe the picture for a blind student in one sentence of at most 150 characters. Do not '
                    . 'begin with "picture of". Use the language of the title. Return JSON {"alt":"..."}.',
                    'Title: ' . $problem->text,
                    $media
                );
                $drafts['alts'][$problem->id] = is_string($answer->alt ?? null) ? \core_text::substr($answer->alt, 0, 250) : '';
            } else if (
                $problem->kind === 'captions' && ai_client::can_transcribe()
                && $media->get_filesize() <= self::MAXRECORDING
            ) {
                $drafts['captions'][$problem->id] = $client->transcribe($media);
            }
        }
        return $drafts;
    }

    /**
     * File inside of a package, as a temporary stored file.
     *
     * @param \stored_file $package
     * @param string $path
     * @return \stored_file|null
     */
    private static function media(\stored_file $package, string $path): ?\stored_file {
        global $USER;
        if (preg_match('~^https?://|\.\.~', $path)) {
            return null;
        }
        $folder = make_request_directory();
        $package->copy_content_to($folder . '/package.zip');
        $zip = new \ZipArchive();
        $zip->open($folder . '/package.zip');
        $path = preg_replace('/#tmp$/', '', $path);
        $stat = $zip->statName('content/' . $path);
        $data = $stat && $stat['size'] <= self::MAXRECORDING ? $zip->getFromName('content/' . $path) : false;
        $zip->close();
        if ($data === false) {
            return null;
        }
        return get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => clean_filename(basename($path)),
            'userid' => $USER->id,
        ], $data);
    }
}
