<?php

namespace App\Services\Equipment;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Models\Department;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ImportTemplate
{
    private const EXAMPLES = [
        ['', 'ثلاجة عرض', 'Refrigeration', null, 'المطبخ الرئيسي', 'Working', 'Samsung', 'RS-500', 'SN-12345', '2025-01-15', 'شركة التبريد', 2500, 'Yes', '2025-01-15', '2027-01-15', 'شركة التبريد', 'W-889', 'ملاحظات'],
        ['EQ-0101', 'فرن غاز', 'KitchenEquipment', null, 'المطبخ', 'Working', 'Zanussi', 'ZG-4', '', '2024-06-01', '', 1800, 'No', '', '', '', '', ''],
    ];

    private const WIDE = ['name', 'notes', 'location', 'vendor', 'warranty_provider'];

    private const HEADER_FILL = 'FF1F4E79';

    private const REQUIRED_FILL = 'FFC00000';

    public function build(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $entry = $spreadsheet->getActiveSheet()->setTitle(__('EquipmentRegistry'));
        $help = $spreadsheet->createSheet()->setTitle(__('Import_HelpSheet'));
        $lists = $spreadsheet->createSheet()->setTitle('Lists');
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $sheet->setRightToLeft(app()->getLocale() === 'ar');
        }

        $departments = Department::active()->ordered()->get()->map(fn (Department $department) => $department->localized_name)->all();
        $ranges = $this->fillLists($lists, [
            'category' => [__('Category'), ...array_values(EquipmentCategory::options())],
            'department' => [__('Department'), ...$departments],
            'status' => [__('Status'), ...array_values(EquipmentStatus::options())],
            'has_warranty' => [__('Warranty'), __('Yes'), __('No')],
        ]);
        $this->fillHelp($help);
        $this->fillEntry($entry, $ranges, $departments[0] ?? '');

        return $spreadsheet;
    }

    /**
     * @param  array<string, list<string>>  $lists  field => heading followed by its values
     * @return array<string, string> field => cell range of its values
     */
    private function fillLists(Worksheet $sheet, array $lists): array
    {
        $ranges = [];
        foreach (array_keys($lists) as $i => $field) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->fromArray(array_map(fn (string $value) => [$value], $lists[$field]), null, "{$letter}1");
            $sheet->getColumnDimension($letter)->setWidth(28);
            if (count($lists[$field]) > 1) {
                $ranges[$field] = "'Lists'!\${$letter}\$2:\${$letter}\$".count($lists[$field]);
            }
        }
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);

        return $ranges;
    }

    private function fillHelp(Worksheet $sheet): void
    {
        $sheet->getColumnDimension('A')->setWidth(110);
        $sheet->getStyle('A:A')->getAlignment()->setWrapText(true);
        $sheet->fromArray(array_map(fn (string $line) => [$line], explode("\n", __('Import_HelpText'))));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
    }

    /** @param  array<string, string>  $ranges */
    private function fillEntry(Worksheet $sheet, array $ranges, string $department): void
    {
        foreach (EquipmentImporter::FIELDS as $i => $field) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $required = in_array($field, EquipmentImporter::REQUIRED, true);
            $sheet->getColumnDimension($letter)->setWidth(in_array($field, self::WIDE, true) ? 26 : 16);
            $sheet->getStyle("{$letter}:{$letter}")->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'numberFormat' => ['formatCode' => match ($field) {
                    'purchase_date', 'warranty_start', 'warranty_end' => 'yyyy-mm-dd',
                    'purchase_price' => '#,##0.00',
                    default => '@',
                }],
            ]);
            $sheet->setCellValue("{$letter}1", __('Import_'.$field).($required ? ' *' : ''));
            $sheet->getStyle("{$letter}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $required ? self::REQUIRED_FILL : self::HEADER_FILL]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            if (isset($ranges[$field])) {
                $sheet->setDataValidation("{$letter}2:{$letter}".(EquipmentImporter::MAX_ROWS + 1), $this->dropdown($ranges[$field]));
            }
            foreach (self::EXAMPLES as $row => $example) {
                $sheet->setCellValue($letter.($row + 2), match ($field) {
                    'department' => $department,
                    'category' => EquipmentCategory::from($example[$i])->label(),
                    'status' => EquipmentStatus::from($example[$i])->label(),
                    'has_warranty' => __($example[$i]),
                    default => $example[$i],
                });
            }
        }
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$letter}1");
    }

    private function dropdown(string $range): DataValidation
    {
        return (new DataValidation)->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
            ->setErrorTitle(__('Import_InvalidValue'))->setError(__('Import_PickFromList'))
            ->setFormula1($range);
    }
}
