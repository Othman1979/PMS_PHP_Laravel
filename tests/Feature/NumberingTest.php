<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\SparePart;
use App\Models\User;
use App\Services\Equipment\EquipmentImporter;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class NumberingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    /** @return array<string, mixed> */
    private function machine(string $code): array
    {
        return [
            'name' => trim('Ice machine '.$code), 'code' => $code, 'department_id' => Department::firstOrFail()->id,
            'category' => EquipmentCategory::Refrigeration->value, 'status' => EquipmentStatus::Working->value,
        ];
    }

    private function complaint(): MaintenanceRequest
    {
        return app(RequestWorkflow::class)->create(auth()->user(), null, Department::firstOrFail()->id, 'Leak', Priority::default(), location: 'Hall');
    }

    public function test_requests_count_on_without_holes_or_repeats_and_start_again_each_year(): void
    {
        $this->travelTo('2026-12-31 23:00');
        $this->assertSame('MR-2026-00001', $this->complaint()->request_number);
        rescue(fn () => DB::transaction(fn () => throw new RuntimeException($this->complaint()->request_number)), report: false);
        $second = $this->complaint();
        $this->assertSame('MR-2026-00002', $second->request_number);
        $second->delete();
        $this->assertSame('MR-2026-00003', $this->complaint()->request_number);

        $this->travelTo('2027-01-01 00:30');
        $this->assertSame('MR-2027-00001', $this->complaint()->request_number);
    }

    public function test_equipment_and_parts_count_on_after_a_typed_number(): void
    {
        $this->post('/equipment', $this->machine('EQ-0041'))->assertSessionHasNoErrors();
        $this->get('/equipment/create')->assertSee('EQ-0042');
        $this->post('/equipment', $this->machine(''))->assertSessionHasNoErrors();
        $this->assertSame('EQ-0042', Equipment::where('name', 'Ice machine')->value('code'));
        $this->post('/equipment', $this->machine('EQ-0042'))->assertSessionHasErrors('code');

        $highest = SparePart::max('part_number');
        $this->post('/parts', ['name' => 'Fuse', 'quantity' => 1, 'minimum_quantity' => 0, 'unit_cost' => 1])->assertSessionHasNoErrors();
        $this->assertSame(++$highest, SparePart::where('name', 'Fuse')->value('part_number'));
    }

    public function test_an_import_numbers_empty_rows_after_the_codes_in_the_file(): void
    {
        $row = fn (string $code): array => ['errors' => [], 'exists' => false, 'data' => $this->machine($code)];

        app(EquipmentImporter::class)->import([$row(''), $row('EQ-0101')], false);

        $this->assertSame('EQ-0102', Equipment::where('name', 'Ice machine')->value('code'));
    }
}
