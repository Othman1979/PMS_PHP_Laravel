<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\StockMovementType;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\GoodsReceipt;
use App\Models\MaintenanceRequest;
use App\Models\PreventiveMaintenancePlan;
use App\Models\Priority;
use App\Models\PurchaseRequest;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\UserGroup;
use App\Reports\ReportFilters;
use App\Reports\RequestsReport;
use App\Reports\StockReport;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class LongListsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    public function test_stock_buttons_of_every_row_use_the_shared_forms(): void
    {
        $part = SparePart::query()->firstOrFail();

        $page = $this->get(route('parts.index'))->assertOk();

        $page->assertSee('form="adjustForm" formaction="'.route('parts.adjust', $part).'" name="delta" value="-1"', false);
        $page->assertSee('form="deleteForm" formaction="'.route('parts.destroy', $part).'"', false);
        $this->assertSharedForms($page->getContent(), ['adjustForm' => null, 'deleteForm' => 'DELETE']);
    }

    public function test_plan_buttons_of_every_row_use_the_shared_forms(): void
    {
        $plan = PreventiveMaintenancePlan::query()->first() ?? PreventiveMaintenancePlan::create([
            'equipment_id' => Equipment::query()->firstOrFail()->id, 'task_description_en' => 'Check', 'task_description_ar' => 'فحص',
            'strategy' => 'TimeBased', 'frequency_days' => 30, 'next_due_date' => today(), 'is_active' => true,
        ]);

        $page = $this->get(route('pm.index'))->assertOk();

        $page->assertSee('form="doneForm" formaction="'.route('pm.done', $plan).'"', false);
        $page->assertSee('form="deleteForm" formaction="'.route('pm.destroy', $plan).'"', false);
        $this->assertSharedForms($page->getContent(), ['doneForm' => null, 'deleteForm' => 'DELETE']);
    }

    public function test_a_badge_escapes_the_name_and_color_an_admin_typed(): void
    {
        $priority = new Priority(['name_en' => '<b>High</b>', 'name_ar' => '<b>High</b>', 'color' => '"><i>']);

        $badge = (string) $priority->toBadge('fs-6');

        $this->assertStringContainsString('&lt;b&gt;High&lt;/b&gt;', $badge);
        $this->assertStringNotContainsString('<i>', $badge);
        $this->assertStringNotContainsString('<b>', $badge);
    }

    public function test_the_menu_offers_only_what_the_user_may_open(): void
    {
        $group = UserGroup::create(['name_en' => 'Reports', 'name_ar' => 'تقارير']);
        $group->syncPermissions([Permission::ReportsView->value]);
        $manager = User::where('role', 'DepartmentManager')->firstOrFail();
        $manager->groups()->sync([$group->id]);

        $menu = $this->menuOf($manager->fresh());

        $this->assertStringContainsString(route('reports.index'), $menu);
        $this->assertStringContainsString(__('FoodSafetySection'), $menu);
        foreach (['pm.index', 'parts.movements', 'users.index', 'settings.index', 'developer.settings.index'] as $hidden) {
            $this->assertStringNotContainsString('"'.route($hidden).'"', $menu);
        }
        $this->assertStringNotContainsString(__('Administration'), $menu);
    }

    public function test_requests_report_rows_show_equipment_workers_hours_and_costs(): void
    {
        $this->freezeSecond();
        $equipment = Equipment::query()->where('code', 'EQ-FRZ-001')->firstOrFail();
        $lead = User::query()->where('username', 'tech1')->firstOrFail();
        $participant = User::query()->where('username', 'tech2')->firstOrFail();

        $completed = $this->requestCreatedFiveHoursAgo('MR-ROW-1', [
            'equipment_id' => $equipment->id, 'assigned_technician_id' => $lead->id, 'status' => 'Completed',
            'completed_at' => now()->subMinutes(100), 'cost_labor' => 12.5, 'cost_parts' => 7.25,
        ]);
        $completed->teamMembers()->create(['user_id' => $lead->id, 'worked_at' => now(), 'worked_as_lead' => true]);
        $completed->teamMembers()->create(['user_id' => $participant->id, 'worked_at' => now(), 'worked_as_lead' => false]);
        $this->requestCreatedFiveHoursAgo('MR-ROW-2', ['assigned_technician_id' => $lead->id, 'status' => 'Completed', 'completed_at' => now()]);
        $this->requestCreatedFiveHoursAgo('MR-ROW-3', ['equipment_id' => $equipment->id, 'status' => 'New']);

        $rows = (new RequestsReport)->rows(ReportFilters::fromRequest(new Request, [], null))->keyBy('request_number');

        $worker = fn (User $user, string $part) => $user->full_name.' ('.__($part).' — '.$user->specialtyLabel().')';
        $expected = [
            'MR-ROW-1' => [$equipment->labelWithDepartment(), $worker($lead, 'LeadTechnician').' / '.$worker($participant, 'Participant'), 3.3, 19.75],
            'MR-ROW-2' => [__('GeneralFault'), $lead->full_name, 5.0, 0.0],
            'MR-ROW-3' => [$equipment->labelWithDepartment(), '-', null, 0.0],
        ];
        foreach ($expected as $number => $values) {
            $row = $rows->get($number);
            $this->assertSame($values, [$row['equipment'], $row['workers'], $row['hours'], $row['cost']], $number);
        }
    }

    public function test_stock_report_rows_show_where_each_movement_came_from(): void
    {
        ['part' => $part, 'receipt' => $receipt, 'repair' => $repair, 'general' => $general] = $this->createFourMovements();

        $rows = (new StockReport)->rows(ReportFilters::fromRequest(new Request(['spare_part_id' => $part->id]), ['spare_part_id'], null));

        $row = fn (string $date, StockMovementType $type, int $quantity, float $unitCost, float $value, int $balance, array $source) => [
            'date' => $date, 'part' => 'Row Valve', 'part_number' => 'RV-1', 'type' => $type->label(), 'type_class' => $type->badge(),
            'quantity' => $quantity, 'unit_cost' => $unitCost, 'value' => $value, 'balance_after' => $balance, ...$source,
        ];
        $none = ['request_number' => null, 'request_url' => null, 'equipment' => '-', 'department' => '-'];
        $admin = User::query()->where('username', 'admin')->value('full_name');
        $technician = User::query()->where('username', 'tech1')->value('full_name');
        $kitchen = Department::query()->where('name_en', 'Kitchen')->firstOrFail()->localized_name;
        $this->assertSame([
            $row('2026-03-04', StockMovementType::Receipt, 5, 60.5, 302.5, 15,
                [...$none, 'receipt' => $receipt->number, 'user' => $admin, 'note' => '']),
            $row('2026-03-03', StockMovementType::Issue, -2, 7.25, 14.5, 13, [
                'request_number' => 'MR-ROW-1', 'request_url' => route('requests.show', $repair),
                'equipment' => 'Main Kitchen Freezer #1 · '.$kitchen, 'department' => $repair->department->localized_name,
                'receipt' => '-', 'user' => $technician, 'note' => '',
            ]),
            $row('2026-03-02', StockMovementType::Issue, -1, 3.0, 3.0, 12, [
                'request_number' => 'MR-ROW-2', 'request_url' => route('requests.show', $general),
                'equipment' => '-', 'department' => $general->department->localized_name,
                'receipt' => '-', 'user' => $technician, 'note' => '',
            ]),
            $row('2026-03-01', StockMovementType::Adjustment, 3, 0.0, 0.0, 15,
                [...$none, 'receipt' => '-', 'user' => '-', 'note' => 'OpeningBalance']),
        ], $rows->all());
    }

    public function test_stock_movements_page_shows_the_reference_and_user_of_each_movement(): void
    {
        ['part' => $part, 'receipt' => $receipt, 'repair' => $repair, 'general' => $general] = $this->createFourMovements();

        $page = $this->get(route('parts.movements', ['spare_part_id' => $part->id]))->assertOk();

        foreach ([route('receipts.show', $receipt), route('requests.show', $repair), route('requests.show', $general)] as $link) {
            $page->assertSee('href="'.$link.'"', false);
        }
        preg_match('/<tbody>(.*?)<\/tbody>/s', $page->getContent(), $body);
        preg_match_all('/<tr>(.*?)<\/tr>/s', $body[1], $lines);
        $cells = array_map(function (string $line) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $line, $columns);

            return array_map(fn (string $cell) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($cell), ENT_QUOTES))), $columns[1]);
        }, $lines[1]);
        $admin = User::query()->where('username', 'admin')->value('full_name');
        $technician = User::query()->where('username', 'tech1')->value('full_name');
        $this->assertSame([
            ['2026-03-04 10:05', 'Row Valve', StockMovementType::Receipt->label(), '+5', '60.50', '15', $receipt->number.' (PR-ROW-1) Row Supplies', $admin],
            ['2026-03-03 09:30', 'Row Valve', StockMovementType::Issue->label(), '-2', '7.25', '13', 'MR-ROW-1 Main Kitchen Freezer #1 — '.$repair->department->localized_name, $technician],
            ['2026-03-02 08:00', 'Row Valve', StockMovementType::Issue->label(), '-1', '3.00', '12', 'MR-ROW-2 — '.$general->department->localized_name, $technician],
            ['2026-03-01 07:00', 'Row Valve', StockMovementType::Adjustment->label(), '+3', '0.00', '15', __('OpeningBalance'), ''],
        ], $cells);
    }

    /**
     * One movement each from a goods receipt, a repair of equipment, a general fault and a manual adjustment without a user.
     *
     * @return array{part: SparePart, receipt: GoodsReceipt, repair: MaintenanceRequest, general: MaintenanceRequest}
     */
    private function createFourMovements(): array
    {
        $admin = User::query()->where('username', 'admin')->value('id');
        $technician = User::query()->where('username', 'tech1')->value('id');
        $part = SparePart::create(['name' => 'Row Valve', 'part_number' => 'RV-1', 'quantity' => 15, 'minimum_quantity' => 0, 'unit_cost' => 1]);
        $purchase = PurchaseRequest::create(['number' => 'PR-ROW-1', 'created_by_id' => $admin, 'status' => 'Received']);
        $receipt = GoodsReceipt::create([
            'number' => 'GR-ROW-1', 'purchase_request_id' => $purchase->id, 'received_at' => '2026-03-04 10:05:00', 'received_by_id' => $admin, 'supplier' => 'Row Supplies',
        ]);
        $repair = $this->requestCreatedFiveHoursAgo('MR-ROW-1', [
            'equipment_id' => Equipment::query()->where('code', 'EQ-FRZ-001')->value('id'),
            'department_id' => Department::query()->where('name_en', 'Hall')->value('id'), 'status' => 'InProgress',
        ]);
        $general = $this->requestCreatedFiveHoursAgo('MR-ROW-2', [
            'department_id' => Department::query()->where('name_en', 'Management')->value('id'), 'status' => 'InProgress',
        ]);

        foreach ([
            ['2026-03-01 07:00:00', 'Adjustment', 3, 15, 0, ['note' => 'OpeningBalance']],
            ['2026-03-02 08:00:00', 'Issue', -1, 12, 3, ['maintenance_request_id' => $general->id, 'user_id' => $technician]],
            ['2026-03-03 09:30:00', 'Issue', -2, 13, 7.25, ['maintenance_request_id' => $repair->id, 'user_id' => $technician]],
            ['2026-03-04 10:05:00', 'Receipt', 5, 15, 60.5, ['goods_receipt_id' => $receipt->id, 'user_id' => $admin]],
        ] as [$date, $type, $quantity, $balance, $unitCost, $source]) {
            StockMovement::create([
                'spare_part_id' => $part->id, 'date' => $date, 'type' => $type, 'quantity' => $quantity, 'balance_after' => $balance, 'unit_cost' => $unitCost, ...$source,
            ]);
        }

        return ['part' => $part, 'receipt' => $receipt, 'repair' => $repair, 'general' => $general];
    }

    /** @param  array<string, mixed>  $attributes */
    private function requestCreatedFiveHoursAgo(string $number, array $attributes): MaintenanceRequest
    {
        $request = new MaintenanceRequest([
            'request_number' => $number, 'department_id' => Equipment::query()->firstOrFail()->department_id,
            'created_by_id' => User::query()->where('username', 'employee')->firstOrFail()->id,
            'description' => 'Row', 'priority_id' => Priority::query()->firstOrFail()->id, ...$attributes,
        ]);
        $request->forceFill(['created_at' => now()->subHours(5)])->save();

        return $request;
    }

    private function menuOf(User $user): string
    {
        $this->assertSame(1, preg_match('/<nav class="navpane".*?<\/nav>/s', $this->actingAs($user)->get(route('requests.index'))->assertOk()->getContent(), $menu));

        return $menu[0];
    }

    /** @param array<string, string|null> $forms form id => spoofed method */
    private function assertSharedForms(string $html, array $forms): void
    {
        foreach ($forms as $id => $method) {
            $this->assertSame(1, preg_match('/<form id="'.$id.'" method="post"[^>]*>(.*?)<\/form>/s', $html, $form), "$id is missing");
            $this->assertStringContainsString('name="_token"', $form[1]);
            $this->assertSame($method !== null, str_contains($form[1], 'name="_method" value="'.$method.'"'));
        }
    }
}
