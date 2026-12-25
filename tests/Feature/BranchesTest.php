<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\Setting;
use App\Models\User;
use App\Reports\ReportFilters;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class BranchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function request(Department $department, string $description): MaintenanceRequest
    {
        return app(RequestWorkflow::class)->create($this->user('admin'), null, $department->id, $description, Priority::default());
    }

    /** @return array{Branch, Department, Department} */
    private function secondBranch(): array
    {
        $marj = Branch::create(['name_en' => 'Marj Al Hamam', 'name_ar' => 'مرج الحمام', 'is_active' => true]);
        $marjKitchen = Department::create(['branch_id' => $marj->id, 'name_en' => 'Kitchen', 'name_ar' => 'المطبخ']);

        return [$marj, $marjKitchen, Department::query()->where('branch_id', '!=', $marj->id)->firstOrFail()];
    }

    public function test_existing_departments_belong_to_the_main_branch_and_show_no_branch_name(): void
    {
        $main = Branch::sole();

        $this->assertSame('الفرع الرئيسي', $main->name_ar);
        $this->assertSame(0, Department::query()->where('branch_id', '!=', $main->id)->orWhereNull('branch_id')->count());

        $department = Department::query()->firstOrFail();
        $this->assertSame($department->name_ar, $department->localized_name);
        $this->actingAs($this->user('admin'))->get('/')->assertOk()->assertDontSee(__('AllBranches'));
    }

    public function test_admin_manages_branches_and_cannot_delete_one_with_departments(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('branches.store'), ['name_en' => 'Marj Al Hamam', 'name_ar' => 'مرج الحمام', 'is_active' => '1'])
            ->assertRedirect(route('branches.index'));
        $marj = Branch::where('name_en', 'Marj Al Hamam')->firstOrFail();

        $this->post(route('departments.store'), ['branch_id' => $marj->id, 'name_en' => 'Kitchen', 'name_ar' => 'المطبخ', 'is_active' => '1'])
            ->assertRedirect(route('departments.index'));
        $this->get(route('branches.index'))->assertOk()->assertSee('مرج الحمام');

        $this->delete(route('branches.destroy', $marj))->assertSessionHas('err', 'Error_HasRelated');
        $this->assertModelExists($marj);

        $this->actingAs($this->user('employee'))->get(route('branches.index'))->assertForbidden();
    }

    public function test_department_name_includes_its_branch_once_there_are_two_branches(): void
    {
        [, $marjKitchen] = $this->secondBranch();

        $this->assertSame('المطبخ - مرج الحمام', $marjKitchen->fresh()->localized_name);
    }

    public function test_phone_names_departments_with_their_branch(): void
    {
        [, $marjKitchen] = $this->secondBranch();
        Equipment::where('code', 'EQ-FRZ-001')->firstOrFail()->update(['department_id' => $marjKitchen->id]);
        $this->user('employee')->forceFill(['department_id' => $marjKitchen->id, 'api_token' => hash('sha256', 'phone')])->save();
        $this->withToken('phone');

        $this->assertEquals(
            [['id' => $marjKitchen->id, 'en' => 'Kitchen - Marj Al Hamam', 'ar' => 'المطبخ - مرج الحمام', 'branch' => null]],
            $this->getJson('/api/request-options')->assertOk()->json('departments'));
        $this->getJson('/api/equipment?q=EQ-FRZ-001')->assertOk()
            ->assertJsonPath('items.0.departmentEn', 'Kitchen - Marj Al Hamam')
            ->assertJsonPath('items.0.departmentAr', 'المطبخ - مرج الحمام');
    }

    public function test_dashboard_shows_both_branches_and_filters_to_one(): void
    {
        [$marj, $marjKitchen, $mainDepartment] = $this->secondBranch();
        $marjRequest = $this->request($marjKitchen, 'Marj oven');
        $mainRequest = $this->request($mainDepartment, 'Main fryer');
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/')->assertOk()
            ->assertSee(__('AllBranches'))
            ->assertSee($marjRequest->request_number)->assertSee($mainRequest->request_number)
            ->assertSee('المطبخ - مرج الحمام');

        $this->get('/?branch_id='.$marj->id)->assertOk()
            ->assertSee($marjRequest->request_number)->assertDontSee($mainRequest->request_number);
    }

    public function test_request_list_equipment_list_and_reports_filter_by_branch(): void
    {
        [$marj, $marjKitchen, $mainDepartment] = $this->secondBranch();
        $marjRequest = $this->request($marjKitchen, 'Marj oven');
        $mainRequest = $this->request($mainDepartment, 'Main fryer');
        $marjOven = Equipment::query()->firstOrFail();
        $marjOven->update(['department_id' => $marjKitchen->id, 'name' => 'Marj oven unit']);
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('requests.index', ['branch_id' => $marj->id]))->assertOk()
            ->assertSee($marjRequest->request_number)->assertDontSee($mainRequest->request_number);

        $mainEquipment = Equipment::query()->whereKeyNot($marjOven->id)->firstOrFail();
        $this->get(route('equipment.index', ['branch_id' => $marj->id]))->assertOk()
            ->assertSee('Marj oven unit')->assertDontSee($mainEquipment->code);

        $filters = ReportFilters::fromRequest(Request::create('/', 'GET', ['branch_id' => $marj->id]), ['department_id'], null);
        $this->assertSame([$marjRequest->id], $filters->requests()->pluck('id')->all());
        $this->assertTrue($filters->has('branch_id'));
    }

    public function test_branch_dashboard_food_safety_and_all_branches_filter_ignore_other_branches(): void
    {
        [$marj, , $mainDepartment] = $this->secondBranch();
        $mainRequest = $this->request($mainDepartment, 'Main fryer');
        $mainRequest->update(['food_safety_impact' => true]);
        $admin = $this->user('admin');
        Setting::set(Setting::DASHBOARD_WIDGETS, 'food_safety');

        $this->actingAs($admin)->get('/?branch_id='.$marj->id)->assertOk()
            ->assertViewHas('foodSafety', fn (array $f) => $f['openFaults'] === 0)
            ->assertSee(route('requests.index', ['food_safety' => 1, 'branch_id' => $marj->id]));
        $this->get('/')->assertViewHas('foodSafety', fn (array $f) => $f['openFaults'] >= 1);

        $this->get(route('requests.index', ['branch_id' => $marj->id]))->assertOk()->assertDontSee($mainRequest->request_number);
        $this->get(route('requests.index', ['branch_id' => '']))->assertOk()->assertSee($mainRequest->request_number);
    }
}
