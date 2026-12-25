<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EquipmentImportSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    /** @param  list<array<string, mixed>>  $rows  field => value; the first row's keys become the headers */
    private function preview(array $rows): TestResponse
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()
            ->fromArray(array_map(fn (string $field) => __('Import_'.$field), array_keys($rows[0])), null, 'A1')
            ->fromArray(array_map(array_values(...), $rows), null, 'A2');
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $this->post(route('equipment.import.preview'), [
            'file' => new UploadedFile($path, 'equipment.xlsx', null, null, true),
        ])->assertOk();
    }

    private function update(array $row): Equipment
    {
        $this->preview([$row])->assertViewHas('existing', 1);
        $this->post(route('equipment.import.store'), ['update_existing' => '1'])->assertRedirect(route('equipment.index'));

        return Equipment::where('code', $row['code'])->firstOrFail();
    }

    private function freezer(array $attributes = []): Equipment
    {
        $freezer = Equipment::where('code', 'EQ-FRZ-001')->firstOrFail();
        $freezer->update(['purchase_price' => 5000, 'status' => EquipmentStatus::OutOfService, ...$attributes]);

        return $freezer->fresh();
    }

    /** @return array<string, string> */
    private function required(Equipment $equipment, string $name = 'Renamed'): array
    {
        return ['code' => $equipment->code, 'name' => $name, 'category' => EquipmentCategory::Refrigeration->label(), 'department' => $equipment->department->name_en];
    }

    public static function blankSheets(): array
    {
        return [
            'columns missing' => [[]],
            'columns blank' => [['status' => '', 'serial_number' => '', 'purchase_price' => '', 'vendor' => '', 'manufacturer' => '', 'location' => '', 'has_warranty' => '', 'warranty_end' => '']],
        ];
    }

    #[DataProvider('blankSheets')]
    public function test_updating_keeps_every_value_the_sheet_does_not_give(array $blanks): void
    {
        $before = $this->freezer();

        $after = $this->update([...$this->required($before), ...$blanks]);

        $this->assertSame('Renamed', $after->name);
        $kept = ['status', 'serial_number', 'purchase_price', 'purchase_date', 'vendor', 'manufacturer', 'model', 'location', 'has_warranty', 'warranty_start', 'warranty_end', 'warranty_provider'];
        $this->assertEquals($before->only($kept), $after->only($kept));
    }

    public function test_answering_no_to_warranty_clears_the_stored_warranty(): void
    {
        $after = $this->update([...$this->required($this->freezer()), 'has_warranty' => 'No']);

        $this->assertFalse($after->has_warranty);
        $this->assertNull($after->warranty_end);
        $this->assertNull($after->warranty_provider);
        $this->assertSame('5000.00', $after->purchase_price);
    }

    public function test_equipment_awaiting_commissioning_cannot_be_imported_as_working(): void
    {
        $freezer = $this->freezer(['commissioned_at' => null]);

        $this->preview([[...$this->required($freezer), 'status' => EquipmentStatus::Working->label()]])
            ->assertViewHas('invalid', 1)
            ->assertSee(__('Error_CommissioningRequired'));
    }

    public function test_a_row_that_cannot_be_saved_leaves_nothing_half_imported(): void
    {
        $freezer = $this->freezer();
        $new = fn (string $code) => [...$this->required($freezer, 'Imported '.$code), 'code' => $code];
        $this->preview([$new('NEW-1'), $new('NEW-2')])->assertViewHas('valid', 2);
        Equipment::create([...$freezer->only(['category', 'department_id', 'status']), 'code' => 'NEW-2', 'name' => 'Added meanwhile']);

        $this->post(route('equipment.import.store'))
            ->assertRedirect(route('equipment.import.create'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('equipment', ['code' => 'NEW-1']);
    }

    public function test_a_bare_year_is_reported_instead_of_becoming_1905(): void
    {
        $row = [...$this->required($this->freezer()), 'code' => 'NEW-1'];

        $rows = $this->preview([[...$row, 'purchase_date' => 2025], [...$row, 'code' => 'NEW-2', 'purchase_date' => 45672]])->viewData('rows');

        $this->assertNotSame([], $rows[0]['errors']);
        $this->assertSame([], $rows[1]['errors']);
        $this->assertSame('2025-01-15', $rows[1]['data']['purchase_date']);
    }
}
