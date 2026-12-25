<?php

namespace App\Services\Equipment;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Models\Department;
use App\Support\Localized;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class ImportValues
{
    /** Excel day numbers for 1954 to 2173; anything smaller is a year typed on its own. */
    private const DAY_NUMBERS = [20000, 100000];

    private const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y'];

    /** @var array<string, array<string, string|int|bool>> field => normalized label => stored value */
    private array $labels = [
        'has_warranty' => [
            '1' => true, 'yes' => true, 'y' => true, 'true' => true, 'نعم' => true, 'يوجد' => true, 'x' => true, '✓' => true,
            '0' => false, 'no' => false, 'n' => false, 'false' => false, 'لا' => false, 'لايوجد' => false, 'لا يوجد' => false,
        ],
    ];

    /** @var array<string, list<int>> normalized name or id => departments using it, one per branch */
    private array $departments = [];

    public function __construct()
    {
        foreach (['category' => EquipmentCategory::cases(), 'status' => EquipmentStatus::cases()] as $field => $cases) {
            foreach ($cases as $case) {
                foreach ([$case->value, ...array_values(Localized::all(fn () => $case->label()))] as $label) {
                    $this->labels[$field][self::normalize($label)] ??= $case->value;
                }
            }
        }
        foreach (Department::all() as $department) {
            foreach (array_unique([self::normalize($department->name_ar), self::normalize($department->name_en), (string) $department->id]) as $name) {
                $this->departments[$name][] = $department->id;
            }
            $this->labels['department'][self::normalize($department->localized_name)] ??= $department->id;
        }
    }

    public static function normalize(string $value): string
    {
        return mb_strtolower(trim(str_replace(['*', '_'], ['', ' '], preg_replace('/\s+/u', ' ', $value) ?? '')));
    }

    public function match(string $field, string $label): string|int|bool|null
    {
        $label = self::normalize($label);
        $sameName = $field === 'department' ? $this->departments[$label] ?? [] : [];

        return count($sameName) === 1 ? $sameName[0] : $this->labels[$field][$label] ?? $sameName[0] ?? null;
    }

    public function cell(mixed $value, string $field): string
    {
        $text = trim((string) $value);

        return match ($field) {
            'purchase_date', 'warranty_start', 'warranty_end' => $this->date($text),
            'purchase_price' => str_replace([',', ' '], '', $text),
            default => $text,
        };
    }

    private function date(string $text): string
    {
        if (is_numeric($text) && $text >= self::DAY_NUMBERS[0] && $text <= self::DAY_NUMBERS[1]) {
            return ExcelDate::excelToDateTimeObject((float) $text)->format('Y-m-d');
        }
        foreach (self::DATE_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $text);
            if ($date !== false && $date->format($format) === $text) {
                return $date->format('Y-m-d');
            }
        }

        return $text;
    }
}
