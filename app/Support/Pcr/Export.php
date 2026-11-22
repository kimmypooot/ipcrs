<?php

namespace App\Support\Pcr;

use App\Models\PcrForm;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The printed form as a PDF (the print page, rendered by dompdf on Legal landscape) or an
 * Excel workbook laid out the same way. Both come from FormPresenter::forPrint, so they
 * always agree with the print page.
 */
class Export
{
    public static function pdf(PcrForm $form, ?string $section): string
    {
        $html = view('forms.print', ['form' => FormPresenter::forPrint($form, $section), 'pdf' => true])->render();

        $options = new Options;
        $options->set(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('Legal', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }

    public static function xlsx(PcrForm $form, ?string $section): string
    {
        $f = FormPresenter::forPrint($form, $section);

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle($f['kind']);
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(8);

        $fields = $f['fields'];
        $subs = fn (array $field) => array_values(array_filter($field['sub_fields'] ?? [], fn ($s) => $s['active'] ?? true));
        $isGroup = fn (array $field) => ($field['data_type'] ?? '') === 'field_group';

        $columns = max(1, (int) array_sum(array_map(fn ($field) => $isGroup($field) ? count($subs($field)) : 1, $fields)));
        $last = Coordinate::stringFromColumnIndex($columns);
        $row = 1;

        $merged = function (int $r, string $text, array $style = [], int $from = 1, ?int $to = null) use ($sheet, $columns): void {
            $to ??= $columns;
            $a = Coordinate::stringFromColumnIndex($from).$r;
            $b = Coordinate::stringFromColumnIndex($to).$r;
            $sheet->mergeCells("$a:$b");
            $sheet->setCellValue($a, $text);
            $sheet->getStyle("$a:$b")->applyFromArray($style + ['alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP]]);
        };

        $center = ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true], 'font' => ['bold' => true]];

        $merged($row++, mb_strtoupper($f['title']).' ('.$f['kind'].')', $center + ['font' => ['bold' => true, 'size' => 12]]);
        $merged($row++, "I, {$f['owner']['position']} ".mb_strtoupper($f['owner']['name']).", commit to deliver and agree to be rated on the attainment of the following targets in accordance with the indicated measures for the period {$f['period']}.", $center);
        $row++;

        // Reviewed by / Approved by.
        $half = intdiv($columns, 2);
        $sheet->getRowDimension($row)->setRowHeight(14);
        $merged($row, 'Reviewed by:', ['font' => ['bold' => true]], 1, max(1, $half));
        $merged($row++, 'Approved by:', ['font' => ['bold' => true]], $half + 1, $columns);
        $sheet->getRowDimension($row)->setRowHeight(34);
        $row++;
        $merged($row, mb_strtoupper($f['supervisor']['name'] ?? '')."\n".($f['supervisor']['position'] ?? ''), $center, 1, max(1, $half));
        $merged($row++, mb_strtoupper($f['office_head']['name'] ?? '(Head of Office)')."\n".($f['office_head']['position'] ?? ''), $center, $half + 1, $columns);
        $sheet->getRowDimension($row - 1)->setRowHeight(24);
        $row++;

        // Header (two rows when there are groups).
        $hasGroups = collect($fields)->contains(fn ($field) => $isGroup($field) && count($subs($field)) > 0);
        $head1 = $row;
        $head2 = $row + 1;
        $col = 1;

        foreach ($fields as $field) {
            if ($isGroup($field)) {
                $subFields = $subs($field);

                if ($subFields === []) {
                    continue;
                }

                $a = Coordinate::stringFromColumnIndex($col).$head1;
                $b = Coordinate::stringFromColumnIndex($col + count($subFields) - 1).$head1;
                $sheet->mergeCells("$a:$b");
                $sheet->setCellValue($a, $field['label']);

                foreach ($subFields as $i => $sub) {
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex($col + $i).$head2, $sub['label']);
                }

                $col += count($subFields);
            } else {
                $letter = Coordinate::stringFromColumnIndex($col);

                if ($hasGroups) {
                    $sheet->mergeCells("{$letter}{$head1}:{$letter}{$head2}");
                }

                $sheet->setCellValue("{$letter}{$head1}", $field['label']);
                $col++;
            }
        }

        $headEnd = $hasGroups ? $head2 : $head1;
        $sheet->getStyle("A{$head1}:{$last}{$headEnd}")->applyFromArray($center + ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']]]);
        $row = $headEnd + 1;
        $tableStart = $head1;

        $show = fn ($v) => is_array($v) ? implode(', ', $v) : (string) ($v ?? '');

        foreach ($f['functions'] as $fn) {
            $merged($row, "{$fn['name']} ({$fn['percent']}%)", ['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBE5F1']]]);
            $row++;

            foreach ($f['data'][$fn['key']] ?? [] as $data) {
                $col = 1;

                foreach ($fields as $field) {
                    if ($isGroup($field)) {
                        foreach ($subs($field) as $sub) {
                            $sheet->setCellValue(Coordinate::stringFromColumnIndex($col++).$row, $show(($data[$field['field_key']] ?? [])[$sub['field_key']] ?? ''));
                        }
                    } else {
                        $sheet->setCellValue(Coordinate::stringFromColumnIndex($col++).$row, $show($data[$field['field_key']] ?? ''));
                    }
                }

                $row++;
            }
        }

        $merged($row, 'Final Average Rating: '.($f['final'] ?? ''), $center + ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']]]);
        $row++;
        $merged($row++, 'Comments and Recommendations for Development Purpose', ['font' => ['bold' => true]]);
        $merged($row, (string) ($f['data']['comments'] ?? ''));
        $sheet->getRowDimension($row)->setRowHeight(40);

        $sheet->getStyle("A{$tableStart}:{$last}{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("A{$headEnd}:{$last}{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $row += 2;

        $third = max(1, intdiv($columns, 3));
        $merged($row, 'Discussed with:', ['font' => ['bold' => true]], 1, $third);
        $merged($row, 'Assessed by: I certify that I discussed my assessment of the performance with the employee', ['font' => ['bold' => true]], $third + 1, $third * 2);
        $merged($row++, 'Final Rating by:', ['font' => ['bold' => true]], $third * 2 + 1, $columns);
        $sheet->getRowDimension($row)->setRowHeight(34);
        $row++;
        $merged($row, mb_strtoupper($f['owner']['name'])."\n".$f['owner']['position'], $center, 1, $third);
        $merged($row, mb_strtoupper($f['supervisor']['name'] ?? '')."\n".($f['supervisor']['position'] ?? ''), $center, $third + 1, $third * 2);
        $merged($row, mb_strtoupper($f['office_head']['name'] ?? '')."\n".($f['office_head']['position'] ?? ''), $center, $third * 2 + 1, $columns);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row += 2;
        $merged($row, 'Legend: 1 - Quality   2 - Efficiency   3 - Timeliness   4 - Average');

        for ($c = 1; $c <= $columns; $c++) {
            $sheet->getColumnDimensionByColumn($c)->setWidth($c <= 3 ? 34 : 9);
        }

        $sheet->getPageSetup()->setOrientation('landscape')->setPaperSize(5)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getSheetView()->setZoomScale(100);

        $stream = fopen('php://temp', 'r+');
        (new Xlsx($book))->save($stream);
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
