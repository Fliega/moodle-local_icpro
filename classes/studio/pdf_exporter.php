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
use local_icpro\shield\content_tree;
use local_icpro\shield\json_sanitizer;
use local_icpro\shield\type\question;

/**
 * Prints an H5P as a test sheet or as an answer key.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_exporter {
    /** @var int Height of a line for handwriting, in millimetres. */
    private const LINE = 9;

    /**
     * Questions of a package in the form the sheet needs.
     *
     * @param \stdClass $params
     * @param string $library
     * @return array[] With prompt, options, solutions, lines and points.
     */
    public static function questions(\stdClass $params, string $library): array {
        $list = [];
        foreach (content_tree::nodes($params, $library) as $node) {
            if ($node->library === 'H5P.SingleChoiceSet') {
                foreach (\local_icpro\live\question_source::find($node->params, $node->library) as $row) {
                    $list[] = ['prompt' => $row['text'], 'options' => $row['options'], 'lines' => 0, 'points' => 1,
                        'solutions' => array_intersect_key($row['options'], array_flip($row['correct']))];
                }
                continue;
            }
            if (in_array($node->library, json_sanitizer::OPEN, true)) {
                $prompt = question::text($node->params->taskDescription ?? '');
                $list[] = ['prompt' => $prompt === '' ? $node->title : $prompt, 'options' => [], 'solutions' => [], 'lines' => 10,
                    'points' => 0];
                continue;
            }
            $question = question::create($node->library, $node->params);
            if ($question) {
                $list[] = ['prompt' => $question->prompt(), 'options' => array_values($question->options()),
                    'solutions' => $question->solutions(), 'lines' => 0, 'points' => $question->grade('')[1]];
            }
        }
        return $list;
    }

    /**
     * Create the file.
     *
     * @param \stored_file $file
     * @param string $title
     * @param bool $key Whether the answers are printed.
     * @param int $variant Seed for numbers in formulas, so that a sheet and its key fit together.
     * @return string PDF.
     */
    public static function create(\stored_file $file, string $title, bool $key, int $variant): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $content = package::read($file);
        json_sanitizer::personalise($content->params, $content->library, (object) ['formulas' => 1], $variant);
        $questions = self::questions($content->params, $content->library);
        if (!$questions) {
            throw new \moodle_exception('error_noquestions', 'local_icpro');
        }
        $pdf = new \pdf('P', 'mm', 'A4');
        $pdf->SetTitle($title);
        $pdf->SetCreator('Moodle');
        $pdf->setPrintHeader(false);
        $pdf->SetMargins(20, 18, 20);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->SetFont('freesans', '', 11);
        $pdf->AddPage();
        $pdf->SetFontSize(16);
        $pdf->MultiCell(0, 0, $title, 0, 'L');
        $pdf->SetFontSize(11);
        $pdf->Ln(2);
        $heading = $key ? get_string('answerkey', 'local_icpro') : get_string('sheetfields', 'local_icpro');
        $pdf->MultiCell(0, 0, $heading . '   ' . get_string('variant', 'local_icpro', $variant), 0, 'L');
        $pdf->Ln(5);
        foreach ($questions as $number => $question) {
            $pdf->startTransaction();
            $page = $pdf->getPage();
            self::print_question($pdf, $number + 1, $question, $key);
            // A question stays on one page, unless it is longer than a page.
            if ($pdf->getPage() === $page + 1) {
                $pdf = $pdf->rollbackTransaction();
                $pdf->AddPage();
                self::print_question($pdf, $number + 1, $question, $key);
            } else {
                $pdf->commitTransaction();
            }
        }
        return $pdf->Output('', 'S');
    }

    /**
     * Print one question.
     *
     * @param \pdf $pdf
     * @param int $number
     * @param array $question
     * @param bool $key
     */
    private static function print_question(\pdf $pdf, int $number, array $question, bool $key): void {
        $points = $question['points'] ? ' (' . get_string('pointsshort', 'local_icpro', $question['points']) . ')' : '';
        $pdf->SetFont('freesans', 'B', 11);
        $pdf->MultiCell(0, 0, $number . '.  ' . $question['prompt'] . $points, 0, 'L');
        $pdf->SetFont('freesans', '', 11);
        $pdf->Ln(1.5);
        $right = array_map('strval', $question['solutions']);
        foreach ($question['options'] as $option) {
            $height = $pdf->getStringHeight(155, $option);
            $y = $pdf->GetY();
            if ($y + $height > $pdf->getPageHeight() - 20) {
                $pdf->AddPage();
                $y = $pdf->GetY();
            }
            $pdf->Rect(23, $y + 0.8, 3.6, 3.6, $key && in_array((string) $option, $right, true) ? 'DF' : 'D', [], [40, 40, 40]);
            $pdf->SetXY(30, $y);
            $pdf->MultiCell(155, 0, $option, 0, 'L');
            $pdf->Ln(0.8);
        }
        if ($key && $question['solutions']) {
            $pdf->Ln(1);
            $pdf->MultiCell(0, 0, get_string('solution', 'local_icpro', implode('; ', $right)), 0, 'L');
        }
        for ($i = 0; !$key && $i < $question['lines']; $i++) {
            $y = $pdf->GetY() + self::LINE;
            if ($y > $pdf->getPageHeight() - 20) {
                $pdf->AddPage();
                $y = $pdf->GetY() + self::LINE;
            }
            $pdf->Line(20, $y, 190, $y, ['width' => 0.1, 'color' => [120, 120, 120]]);
            $pdf->SetY($y);
        }
        $pdf->Ln(5);
    }
}
