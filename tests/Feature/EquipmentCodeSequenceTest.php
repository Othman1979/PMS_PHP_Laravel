<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\User;
use App\Services\Equipment\EquipmentImporter;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentCodeSequenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Ice machine',
            'category' => EquipmentCategory::Refrigeration->value,
            'department_id' => Department::firstOrFail()->id,
            'status' => EquipmentStatus::Working->value,
            ...$overrides,
        ];
    }

    public function test_form_offers_the_number_after_the_highest_code_even_when_records_are_missing(): void
    {
        Equipment::create($this->form(['code' => 'EQ-0041']));

        $this->get(route('equipment.create'))->assertOk()->assertSee('EQ-0042');
    }

    public function test_equipment_saved_without_a_code_takes_the_next_number_each_time(): void
    {
        Equipment::create($this->form(['code' => 'EQ-0041']));

        $this->post(route('equipment.store'), $this->form(['name' => 'First', 'code' => '']))->assertSessionHasNoErrors();
        $this->post(route('equipment.store'), $this->form(['name' => 'Second']))->assertSessionHasNoErrors();

        $this->assertSame('EQ-0042', Equipment::where('name', 'First')->value('code'));
        $this->assertSame('EQ-0043', Equipment::where('name', 'Second')->value('code'));
    }

    public function test_sequence_starts_at_one_when_no_numbered_code_exists(): void
    {
        $this->post(route('equipment.store'), $this->form())->assertSessionHasNoErrors();

        $this->assertSame('EQ-0001', Equipment::where('name', 'Ice machine')->value('code'));
    }

    public function test_a_typed_code_is_kept_and_a_used_one_is_refused(): void
    {
        $this->post(route('equipment.store'), $this->form(['code' => 'ICE-7']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('equipment', ['code' => 'ICE-7']);

        $this->post(route('equipment.store'), $this->form(['code' => 'ICE-7']))->assertSessionHasErrors('code');
    }

    public function test_editing_still_requires_a_code(): void
    {
        $equipment = Equipment::where('code', 'EQ-POS-001')->firstOrFail();

        $this->put(route('equipment.update', $equipment), $this->form(['code' => '']))->assertSessionHasErrors('code');

        $this->assertSame('EQ-POS-001', $equipment->fresh()->code);
    }

    public function test_import_numbers_blank_rows_after_the_codes_written_in_the_file(): void
    {
        Equipment::create($this->form(['code' => 'EQ-0100']));
        $row = fn (string $code, string $name) => [
            'errors' => [], 'exists' => false, 'data' => $this->form(['code' => $code, 'name' => $name]),
        ];

        $result = app(EquipmentImporter::class)->import([$row('', 'Blank'), $row('EQ-0101', 'Typed')], false);

        $this->assertSame(['created' => 2, 'updated' => 0], $result);
        $this->assertSame('EQ-0102', Equipment::where('name', 'Blank')->value('code'));
    }
}
