<?php

namespace App\Services\Equipment;

use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * @phpstan-type ImportRow array{line: int, id: int|null, data: array<string, mixed>, display: array<string, string>, errors: list<string>, exists: bool}
 */
class EquipmentImporter
{
    public const FIELDS = [
        'code', 'name', 'category', 'department', 'location', 'status', 'manufacturer', 'model', 'serial_number',
        'purchase_date', 'vendor', 'purchase_price', 'has_warranty', 'warranty_start', 'warranty_end',
        'warranty_provider', 'warranty_number', 'notes',
    ];

    public const REQUIRED = ['name', 'category', 'department'];

    public const MAX_ROWS = 2000;

    private const WARRANTY = ['warranty_start', 'warranty_end', 'warranty_provider', 'warranty_number'];

    private const UNKNOWN = [
        'category' => 'Import_UnknownCategory', 'status' => 'Import_UnknownStatus',
        'department' => 'Import_UnknownDepartment', 'has_warranty' => 'Import_UnknownYesNo',
    ];

    /** @return list<ImportRow> */
    public function parse(UploadedFile $file): array
    {
        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $sheet = $reader->setReadDataOnly(true)->load($file->getRealPath())->getSheet(0);
        } catch (Throwable) {
            return [];
        }

        $lastLine = min($sheet->getHighestDataRow(), self::MAX_ROWS + 1);
        $lines = $sheet->rangeToArray("A1:{$sheet->getHighestDataColumn(1)}{$lastLine}", null, false, false);
        $columns = $this->columns(array_shift($lines));
        $values = new ImportValues;
        $existing = Equipment::query()->get(['id', 'code', 'status', 'has_warranty', 'warranty_start', 'warranty_end', 'food_contact', 'is_critical', 'ccp_reference', 'commissioned_at'])
            ->keyBy(fn (Equipment $equipment) => mb_strtolower($equipment->code));
        $labels = collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => __('Import_'.$field)])->all();
        $labels['department_id'] = $labels['department'];

        $rows = [];
        $codes = [];
        foreach ($lines as $i => $cells) {
            $raw = array_fill_keys(self::FIELDS, '');
            foreach ($columns as $column => $field) {
                $raw[$field] = $values->cell($cells[$column], $field);
            }
            if (implode('', $raw) === '') {
                continue;
            }

            $code = mb_strtolower($raw['code']);
            $row = $this->row($raw, $values, $labels, $existing->get($code));
            if ($code !== '' && isset($codes[$code])) {
                $row['errors'][] = __('Import_DuplicateCode', ['line' => $codes[$code]]);
            }
            $codes[$code] = $i + 2;
            $rows[] = ['line' => $i + 2, ...$row];
        }

        return $rows;
    }

    /**
     * @param  list<ImportRow>  $rows
     * @return array{created: int, updated: int}
     */
    public function import(array $rows, bool $updateExisting): array
    {
        return DB::transaction(function () use ($rows, $updateExisting) {
            $done = ['created' => 0, 'updated' => 0];
            $next = Equipment::nextCodeNumber(array_map(fn (array $row) => (string) ($row['data']['code'] ?? ''), $rows));

            foreach ($rows as $row) {
                if ($row['errors'] !== [] || ($row['exists'] && ! $updateExisting)) {
                    continue;
                }
                if ($row['exists']) {
                    Equipment::query()->findOrFail($row['id'])->update(Arr::except($row['data'], 'code'));
                    $done['updated']++;
                } else {
                    Equipment::create([...$row['data'], 'code' => $row['data']['code'] ?: Equipment::formatCode($next++)]);
                    $done['created']++;
                }
            }

            return $done;
        });
    }

    /**
     * @param  list<mixed>  $headers
     * @return array<int, string> column index => field
     */
    private function columns(array $headers): array
    {
        $fields = [];
        foreach (self::FIELDS as $field) {
            foreach ([$field, __('Import_'.$field, [], 'ar'), __('Import_'.$field, [], 'en')] as $label) {
                $fields[ImportValues::normalize($label)] = $field;
            }
        }

        return array_filter(array_map(fn (mixed $header) => $fields[ImportValues::normalize((string) $header)] ?? null, $headers));
    }

    /**
     * @param  array<string, string>  $raw
     * @param  array<string, string>  $labels
     * @return array{id: int|null, data: array<string, mixed>, display: array<string, string>, errors: list<string>, exists: bool}
     */
    private function row(array $raw, ImportValues $values, array $labels, ?Equipment $existing): array
    {
        $errors = [];
        $matched = [];
        foreach (self::UNKNOWN as $field => $message) {
            $matched[$field] = $values->match($field, $raw[$field]);
            if ($raw[$field] !== '' && $matched[$field] === null) {
                $errors[] = __($message, ['value' => $raw[$field]]);
            }
        }
        if ($raw['status'] === '') {
            $matched['status'] = ($existing->status ?? EquipmentStatus::Working)->value;
        } elseif ($matched['status'] === EquipmentStatus::Working->value && $existing?->status !== EquipmentStatus::Working && $existing?->requiresCommissioning()) {
            $errors[] = __('Error_CommissioningRequired');
        }

        $data = [
            ...array_map(fn (string $value) => $value === '' ? null : $value, Arr::except($raw, 'department')),
            'code' => $raw['code'],
            'name' => $raw['name'],
            'category' => $matched['category'],
            'department_id' => $matched['department'],
            'status' => $matched['status'],
            'has_warranty' => $matched['has_warranty'] ?? ($raw['warranty_end'] !== '' || $existing?->has_warranty),
        ];
        if (! $data['has_warranty']) {
            $data = [...$data, ...array_fill_keys(self::WARRANTY, null)];
        } else {
            $data['warranty_start'] ??= $existing?->warranty_start?->format('Y-m-d');
            $data['warranty_end'] ??= $existing?->warranty_end?->format('Y-m-d');
        }
        $errors = [...$errors, ...Validator::make($data, $this->rules(), [], $labels)->errors()->all()];

        return [
            'id' => $existing?->id,
            'data' => $existing === null ? $data : $this->changes($data, $matched['has_warranty'] === false),
            'display' => $raw,
            'errors' => array_values(array_unique($errors)),
            'exists' => $existing !== null,
        ];
    }

    /**
     * A blank cell keeps what is stored; only an explicit "No" removes the warranty.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function changes(array $data, bool $withoutWarranty): array
    {
        $given = array_filter($data, fn (mixed $value) => ! in_array($value, [null, '', false], true));

        return $withoutWarranty ? [...$given, 'has_warranty' => false, ...array_fill_keys(self::WARRANTY, null)] : $given;
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'category' => ['required'],
            'department_id' => ['required'],
            'location' => ['nullable', 'string', 'max:200'],
            'status' => ['required'],
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'vendor' => ['nullable', 'string', 'max:200'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'warranty_start' => ['nullable', 'date_format:Y-m-d'],
            'warranty_end' => ['nullable', 'required_if:has_warranty,true', 'date_format:Y-m-d', 'after_or_equal:warranty_start'],
            'warranty_provider' => ['nullable', 'string', 'max:200'],
            'warranty_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
