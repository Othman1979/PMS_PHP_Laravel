<?php

namespace App\Reports\Export;

use App\Reports\Column;
use App\Reports\Report;
use App\Reports\ReportFilters;
use App\Reports\SummaryReport;
use App\Support\Branding;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class XlsxExporter
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const STYLES = ['money', 'percent', 'hours', 'int'];

    public function response(Report $report, ReportFilters $filters): BinaryFileResponse
    {
        $writer = new XlsxWriter(storage_path('app/exports'), app()->getLocale() === 'ar');

        if ($report instanceof SummaryReport) {
            ['cards' => $cards, 'sections' => $sections] = $report->build($filters);
            $this->sheet($writer, $report, $report->title(), $filters, $report->columns(), [collect($cards)]);
            foreach ($sections as ['title' => $title, 'columns' => $columns, 'rows' => $rows]) {
                $this->sheet($writer, $report, $title, $filters, $columns, [$rows]);
            }
        } else {
            $this->sheet($writer, $report, $report->title(), $filters, $report->columns(), $report->portions($filters));
        }

        return response()->download($writer->save($report->title(), Branding::name()), $report->fileName('xlsx'), ['Content-Type' => self::CONTENT_TYPE])->deleteFileAfterSend();
    }

    /**
     * @param  list<Column>  $columns
     * @param  iterable<int, Collection<int, array<string, mixed>>>  $portions
     */
    private function sheet(XlsxWriter $writer, Report $report, string $title, ReportFilters $filters, array $columns, iterable $portions): void
    {
        $styles = array_map(fn (Column $column) => in_array($column->type, self::STYLES, true) ? $column->type : 'text', $columns);
        $numeric = array_map(fn (Column $column) => $column->isNumeric(), $columns);
        $texts = array_fill(0, count($columns), false);
        $values = fn (array $row): array => array_map(fn (Column $column) => $row[$column->key] ?? null, $columns);

        $writer->startSheet();
        $writer->banner($title, 'title');
        if ($described = $report->describe($filters)) {
            $writer->banner(implode(' · ', array_map(fn (string $label, string $value) => "{$label}: {$value}", array_keys($described), $described)), 'note');
        }
        $writer->banner('', 'note');
        $writer->row(array_column($columns, 'label'), array_fill(0, count($columns), 'header'), $texts);
        $header = $writer->line();

        $totals = [];
        foreach ($portions as $rows) {
            foreach ($rows as $row) {
                $writer->row($values($row), $styles, $numeric);
            }
            foreach ($report->totals($rows, $columns) as $key => $sum) {
                $totals[$key] = round(($totals[$key] ?? 0) + $sum, 2);
            }
        }
        if ($writer->line() === $header) {
            $writer->row([__('NoData'), ...array_fill(1, count($columns) - 1, null)], array_fill(0, count($columns), 'text'), $texts);
        } elseif ($totals !== []) {
            $writer->row([$totals[$columns[0]->key] ?? __('Total'), ...array_slice($values($totals), 1)], $styles, [isset($totals[$columns[0]->key]), ...array_slice($numeric, 1)], total: true);
        }
        $writer->finishSheet($title, $header);
    }
}
