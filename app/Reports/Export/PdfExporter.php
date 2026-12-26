<?php

namespace App\Reports\Export;

use App\Reports\Column;
use App\Reports\Report;
use App\Reports\ReportFilters;
use App\Reports\SummaryReport;
use App\Support\Branding;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

class PdfExporter
{
    private const LETTERS = '\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}';

    private const ARABIC = '/['.self::LETTERS.']/u';

    /** A stretch of text without Arabic letters, which the Arabic font cannot draw. */
    private const LATIN = '/[^\s>'.self::LETTERS.'][^'.self::LETTERS.']*/u';

    public function response(Report $report, ReportFilters $filters): Response
    {
        $rtl = app()->getLocale() === 'ar';
        $shared = ['report' => $report, 'filters' => $filters, 'rtl' => $rtl];
        if ($report instanceof SummaryReport) {
            $view = view('reports.pdf.summary', $shared + $report->build($filters));
        } else {
            $rows = $report->rows($filters);
            $view = view('reports.pdf.grid', $shared + ['columns' => array_values(array_filter($report->columns(), fn (Column $column) => $column->visible)), 'rows' => $rows, 'totals' => $report->totals($rows)]);
        }

        $pdf = $this->document($rtl);
        $pdf->SetTitle($report->title());
        $pdf->SetHTMLFooter($this->withLatinFont('<div style="text-align:center;font-size:8pt;color:#616161">'.e(Branding::name()).' — '.__('Page').' {PAGENO} / {nbpg}</div>'));
        [$head, $body] = explode('<body>', $view->render(), 2);
        $html = $head.'<body>'.$this->withLatinFont($body);
        $this->allowLongHtml($html);
        $pdf->WriteHTML($html);

        return response($pdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$report->fileName('pdf').'"',
        ]);
    }

    /**
     * mPDF can look for a font per letter itself (useSubstitutions), but then every row takes longer than the one before.
     * A cell without any Arabic gets the other font as a whole, which is quicker than a span.
     */
    private function withLatinFont(string $html): string
    {
        $html = preg_replace_callback('/<td class="(num)?">([^<>]+)(?=<\/td>)/', fn (array $cell) => preg_match(self::ARABIC, $cell[2]) === 1
            ? $cell[0]
            : '<td class="latin '.$cell[1].'">'.$cell[2], $html);

        return preg_replace_callback('/(?<!class="latin "|class="latin num")>[^<>]+(?=<)/', fn (array $text) => preg_replace(self::LATIN, '<span class="latin">$0</span>', $text[0]), $html);
    }

    /** Long reports: mPDF needs about 20 ms and 0.3 MB per row, and refuses HTML longer than the backtrack limit. */
    private function allowLongHtml(string $html): void
    {
        ini_set('pcre.backtrack_limit', (string) max((int) ini_get('pcre.backtrack_limit'), strlen($html) * 2));
        $memory = ini_parse_quantity(ini_get('memory_limit'));
        if ($memory !== -1 && $memory < ini_parse_quantity('1G')) {
            ini_set('memory_limit', '1G');
        }
        $seconds = (int) ini_get('max_execution_time');
        if ($seconds > 0 && $seconds < 300 && function_exists('set_time_limit')) {
            set_time_limit(300);
        }
    }

    private function document(bool $rtl): Mpdf
    {
        $tempDir = storage_path('app/mpdf');
        File::ensureDirectoryExists($tempDir);

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'tempDir' => $tempDir,
            'fontDir' => [...(new ConfigVariables)->getDefaults()['fontDir'], resource_path('fonts')],
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                'notokufi' => ['R' => 'NotoKufiArabic-Regular.ttf', 'B' => 'NotoKufiArabic-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
            ],
            'default_font' => 'notokufi',
            'useSubstitutions' => false,
            'packTableData' => true,
            'default_font_size' => 9,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 12,
            'margin_bottom' => 14,
            'autoScriptToLang' => true,
            'autoLangToFont' => false,
        ]);
        $pdf->SetDirectionality($rtl ? 'rtl' : 'ltr');
        $pdf->shrink_tables_to_fit = 1;

        return $pdf;
    }
}
