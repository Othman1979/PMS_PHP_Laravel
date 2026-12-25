<?php

namespace App\Reports\Export;

use App\Reports\Column;
use App\Reports\Report;
use App\Reports\ReportFilters;
use App\Reports\SummaryReport;
use App\Support\Branding;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class XlsxExporter
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const FORMATS = ['money' => '#,##0.00', 'percent' => '0.0"%"', 'hours' => '0.0', 'int' => '#,##0'];

    public function response(Report $report, ReportFilters $filters): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setTitle($report->title())->setCreator(Branding::name());
        $sheet = $spreadsheet->getActiveSheet();

        if ($report instanceof SummaryReport) {
            ['cards' => $cards, 'sections' => $sections] = $report->build($filters);
            $this->fill($sheet, $report->title(), $filters, $report->columns(), collect($cards), []);
            foreach ($sections as ['title' => $title, 'columns' => $columns, 'rows' => $rows]) {
                $this->fill($spreadsheet->createSheet(), $title, $filters, $columns, $rows, $report->totals($rows, $columns));
            }
        } else {
            $rows = $report->rows($filters);
            $this->fill($sheet, $report->title(), $filters, $report->columns(), $rows, $report->totals($rows));
        }

        return response()->streamDownload(fn () => (new Xlsx($spreadsheet))->save('php://output'), $report->fileName('xlsx'), ['Content-Type' => self::CONTENT_TYPE]);
    }

    /**
     * @param  list<Column>  $columns
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, float|int>  $totals
     */
    private function fill(Worksheet $sheet, string $title, ReportFilters $filters, array $columns, Collection $rows, array $totals): void
    {
        $last = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->setTitle(Str::limit(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $title), 28, ''));
        $sheet->setRightToLeft(app()->getLocale() === 'ar');
        $sheet->setCellValue('A1', $title)->mergeCells("A1:{$last}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $header = 3;
        if ($described = $filters->describe()) {
            $sheet->setCellValue('A2', implode(' · ', array_map(fn (string $label, string $value) => "{$label}: {$value}", array_keys($described), $described)));
            $sheet->mergeCells("A2:{$last}2");
            $sheet->getStyle('A2')->getFont()->setItalic(true)->getColor()->setARGB('FF616161');
            $header = 4;
        }

        $first = $line = $header + 1;
        foreach ($rows as $row) {
            $this->write($sheet, $line++, $columns, $row);
        }
        if ($totals !== [] && $rows->isNotEmpty()) {
            $sheet->setCellValue("A{$line}", __('Total'));
            $this->write($sheet, $line, $columns, $totals);
            $sheet->getStyle("A{$line}:{$last}{$line}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF3F3F3']],
            ]);
            $line++;
        }
        $bottom = $line - 1;

        $table = "A{$header}:{$last}{$bottom}";
        $sheet->getStyle($table)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD1D1D1');
        $sheet->setAutoFilter($table)->freezePane("A{$first}");
        foreach ($columns as $i => $column) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$letter}{$header}", $column->label);
            $sheet->getColumnDimension($letter)->setAutoSize(true);
            if ($column->isNumeric() && $bottom >= $first) {
                $sheet->getStyle("{$letter}{$first}:{$letter}{$bottom}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                    'numberFormat' => ['formatCode' => self::FORMATS[$column->type]],
                ]);
            }
        }
        $sheet->getStyle("A{$header}:{$last}{$header}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE5F0FB']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        if ($rows->isEmpty()) {
            $sheet->setCellValue("A{$first}", __('NoData'));
        }
    }

    /**
     * @param  list<Column>  $columns
     * @param  array<string, mixed>  $values
     */
    private function write(Worksheet $sheet, int $line, array $columns, array $values): void
    {
        foreach ($columns as $i => $column) {
            $value = $values[$column->key] ?? '';
            if ($value !== '') {
                $column->isNumeric()
                    ? $sheet->setCellValueExplicit([$i + 1, $line], (float) $value, DataType::TYPE_NUMERIC)
                    : $sheet->setCellValueExplicit([$i + 1, $line], (string) $value, DataType::TYPE_STRING);
            }
        }
    }
}
