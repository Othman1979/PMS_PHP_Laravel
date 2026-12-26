<?php

namespace App\Reports\Export;

use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use ZipArchive;

/**
 * Writes an Excel file row by row through temporary files: a report of three years takes no more memory than one of a day.
 */
final class XlsxWriter
{
    /** Cell styles, in the order of the cellXfs in styles(). */
    private const STYLES = ['title' => 1, 'note' => 2, 'header' => 3, 'text' => 4, 'money' => 5, 'percent' => 6, 'hours' => 7, 'int' => 8];

    private const TOTAL = 5;

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const RELATIONS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** @var list<array{name: string, file: string, filter: string}> */
    private array $sheets = [];

    /** @var resource */
    private $rows;

    private int $line = 0;

    /** @var array<int, int> longest text per column */
    private array $widths = [];

    public function __construct(private readonly string $directory, private readonly bool $rtl)
    {
        File::ensureDirectoryExists($directory);
        foreach (File::files($directory) as $leftover) {
            if ($leftover->getMTime() < time() - 86400) {
                File::delete($leftover->getPathname());
            }
        }
    }

    public function startSheet(): void
    {
        $this->rows = tmpfile();
        $this->line = 0;
        $this->widths = [];
    }

    /** One line across the whole table, above it. */
    public function banner(string $text, string $style): void
    {
        $this->line++;
        fwrite($this->rows, '<row r="'.$this->line.'">'.$this->cell('A'.$this->line, $text, self::STYLES[$style], false).'</row>');
    }

    /**
     * @param  list<mixed>  $values
     * @param  list<string>  $styles  one per value
     * @param  list<bool>  $numeric  one per value
     */
    public function row(array $values, array $styles, array $numeric, bool $total = false): void
    {
        $this->line++;
        $cells = '';
        foreach ($values as $i => $value) {
            $cells .= $this->cell($this->letter($i).$this->line, $value, self::STYLES[$styles[$i]] + ($total ? self::TOTAL : 0), $numeric[$i]);
            $length = min(60, mb_strlen((string) $value));
            if ($length > ($this->widths[$i] ?? 0)) {
                $this->widths[$i] = $length;
            }
        }
        fwrite($this->rows, '<row r="'.$this->line.'">'.$cells.'</row>');
    }

    public function line(): int
    {
        return $this->line;
    }

    /** @param  int  $header  line of the column names; the lines above it are banners */
    public function finishSheet(string $name, int $header): void
    {
        $last = $this->letter(count($this->widths) - 1);
        $table = "A{$header}:{$last}{$this->line}";
        $first = $header + 1;
        $columns = $merged = '';
        foreach ($this->widths as $i => $length) {
            $columns .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.($length * 1.15 + 4).'" customWidth="1"/>';
        }
        for ($line = 1; $line < $header; $line++) {
            $merged .= "<mergeCell ref=\"A{$line}:{$last}{$line}\"/>";
        }

        $file = tempnam($this->directory, 'sheet');
        $sheet = fopen($file, 'wb');
        fwrite($sheet, self::XML.'<worksheet xmlns="'.self::MAIN.'"><sheetViews><sheetView workbookViewId="0"'.($this->rtl ? ' rightToLeft="1"' : '').'>'
            ."<pane ySplit=\"{$header}\" topLeftCell=\"A{$first}\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>{$columns}</cols><sheetData>");
        rewind($this->rows);
        stream_copy_to_stream($this->rows, $sheet);
        fclose($this->rows);
        fwrite($sheet, "</sheetData><autoFilter ref=\"{$table}\"/>".($merged === '' ? '' : '<mergeCells>'.$merged.'</mergeCells>').'</worksheet>');
        fclose($sheet);

        $this->sheets[] = ['name' => $this->uniqueName($name), 'file' => $file, 'filter' => preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $table)];
    }

    /** @return string path of the finished file */
    public function save(string $title, string $creator): string
    {
        $path = tempnam($this->directory, 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $types = $links = $entries = $names = '';
        foreach ($this->sheets as $i => $sheet) {
            $number = $i + 1;
            $zip->addFile($sheet['file'], "xl/worksheets/sheet{$number}.xml");
            $zip->setCompressionName("xl/worksheets/sheet{$number}.xml", ZipArchive::CM_DEFLATE, 2);
            $types .= "<Override PartName=\"/xl/worksheets/sheet{$number}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $links .= "<Relationship Id=\"rId{$number}\" Type=\"".self::RELATIONS."/worksheet\" Target=\"worksheets/sheet{$number}.xml\"/>";
            $entries .= '<sheet name="'.$this->escape($sheet['name'])."\" sheetId=\"{$number}\" r:id=\"rId{$number}\"/>";
            $names .= "<definedName name=\"_xlnm._FilterDatabase\" localSheetId=\"{$i}\" hidden=\"1\">'".$this->escape(str_replace("'", "''", $sheet['name']))."'!{$sheet['filter']}</definedName>";
        }
        $zip->addFromString('[Content_Types].xml', self::XML.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'.$types.'</Types>');
        $zip->addFromString('_rels/.rels', self::XML.'<Relationships xmlns="'.self::PACKAGE.'"><Relationship Id="rId1" Type="'.self::RELATIONS.'/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="'.self::PACKAGE.'/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
        $zip->addFromString('docProps/core.xml', self::XML.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'.$this->escape($title).'</dc:title><dc:creator>'.$this->escape($creator).'</dc:creator></cp:coreProperties>');
        $zip->addFromString('xl/workbook.xml', self::XML.'<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::RELATIONS.'"><sheets>'.$entries.'</sheets><definedNames>'.$names.'</definedNames></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::XML.'<Relationships xmlns="'.self::PACKAGE.'">'.$links.'<Relationship Id="styles" Type="'.self::RELATIONS.'/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->close();
        File::delete(array_column($this->sheets, 'file'));

        return $path;
    }

    private function cell(string $reference, mixed $value, int $style, bool $numeric): string
    {
        if ($value === null || $value === '') {
            return "<c r=\"{$reference}\" s=\"{$style}\"/>";
        }

        return $numeric
            ? "<c r=\"{$reference}\" s=\"{$style}\"><v>".(float) $value.'</v></c>'
            : "<c r=\"{$reference}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".$this->escape(mb_substr((string) $value, 0, 32767)).'</t></is></c>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE);
    }

    private function letter(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index + 1);
    }

    /** Excel allows 31 characters, without the signs of its own addresses, and each name only once. */
    private function uniqueName(string $name): string
    {
        $name = $base = mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $name), 0, 28);
        for ($i = 1; in_array($name, array_column($this->sheets, 'name'), true); $i++) {
            $name = $base.' '.$i;
        }

        return $name;
    }

    private function styles(): string
    {
        $formats = ['text' => 0, 'money' => 4, 'percent' => 164, 'hours' => 165, 'int' => 3];
        $cells = '';
        foreach (['fontId="0" fillId="0"', 'fontId="1" fillId="3" applyFont="1" applyFill="1"'] as $look) {
            foreach ($formats as $type => $format) {
                $align = $type === 'text' ? '' : '<alignment horizontal="right"/>';
                $cells .= "<xf numFmtId=\"{$format}\" {$look} borderId=\"1\" xfId=\"0\" applyBorder=\"1\" applyNumberFormat=\"1\" applyAlignment=\"1\">{$align}</xf>";
            }
        }
        $side = fn (string $name): string => "<{$name} style=\"thin\"><color rgb=\"FFD1D1D1\"/></{$name}>";
        $solid = fn (string $color): string => "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"{$color}\"/></patternFill></fill>";

        return self::XML.'<styleSheet xmlns="'.self::MAIN.'">'
            .'<numFmts count="2"><numFmt numFmtId="164" formatCode="0.0&quot;%&quot;"/><numFmt numFmtId="165" formatCode="0.0"/></numFmts>'
            .'<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font><font><i/><sz val="11"/><color rgb="FF616161"/><name val="Calibri"/></font></fonts>'
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'.$solid('FFE5F0FB').$solid('FFF3F3F3').'</fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>'.implode('', array_map($side, ['left', 'right', 'top', 'bottom'])).'<diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="14"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'.$cells.'</cellXfs></styleSheet>';
    }
}
