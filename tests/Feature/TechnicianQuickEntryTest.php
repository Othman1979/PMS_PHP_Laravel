<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\PostponeReason;
use App\Models\Priority;
use App\Models\RepairAction;
use App\Models\User;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianQuickEntryTest extends TestCase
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

    private function inProgressRequest(): MaintenanceRequest
    {
        $employee = $this->user('employee');
        $mr = app(RequestWorkflow::class)->create($employee, null, $employee->department_id, 'Sink leaking', Priority::default(), location: 'Kitchen');
        $mr->update(['status' => RequestStatus::InProgress, 'assigned_technician_id' => $this->user('tech1')->id]);

        return $mr;
    }

    /** @return array<string, mixed> */
    private function completion(array $extra = []): array
    {
        return [
            'fault_type_id' => FaultType::firstOrFail()->id,
            'fault_cause_id' => FaultCause::firstOrFail()->id,
            'repair_action_id' => RepairAction::where('name_en', 'Part replaced')->value('id'),
            ...$extra,
        ];
    }

    public function test_postponing_records_the_reason_from_the_list(): void
    {
        $mr = $this->inProgressRequest();
        $reason = PostponeReason::where('name_en', 'Waiting for the agent / supplier service')->firstOrFail();

        $this->actingAs($this->user('tech1'))->post("/requests/{$mr->id}/wait-parts", ['postpone_reason_id' => $reason->id, 'note' => 'Compressor ordered'])
            ->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertSame(RequestStatus::WaitingParts, $mr->status);
        $this->assertSame($reason->id, $mr->postpone_reason_id);
        $this->assertSame($reason->localized_name.' — Compressor ordered', $mr->timeline()->latest('id')->value('note'));
        $this->get("/requests/{$mr->id}")->assertOk()->assertSee($reason->localized_name);
    }

    public function test_long_notes_fit_the_timeline_entry(): void
    {
        $mr = $this->inProgressRequest();

        $this->actingAs($this->user('tech1'))->post("/requests/{$mr->id}/wait-parts", [
            'postpone_reason_id' => PostponeReason::firstOrFail()->id, 'note' => str_repeat('x', 1000),
        ])->assertSessionHasNoErrors();

        $this->assertSame(RequestStatus::WaitingParts, $mr->fresh()->status);
        $this->assertSame(1000, mb_strlen($mr->timeline()->latest('id')->value('note')));
    }

    public function test_mobile_postpone_uses_the_same_reason_list(): void
    {
        $mr = $this->inProgressRequest();
        $reason = PostponeReason::firstOrFail();
        $this->user('tech1')->forceFill(['api_token' => hash('sha256', 'tech1-token')])->save();
        $this->withToken('tech1-token');

        $this->getJson('/api/request-options')->assertOk()
            ->assertJsonPath('postponeReasons.0.id', $reason->id)
            ->assertJsonPath('repairActions.0.id', RepairAction::query()->ordered()->value('id'));
        $this->postJson("/api/requests/{$mr->id}/actions/wait-parts", ['postpone_reason_id' => $reason->id])
            ->assertOk()->assertJsonPath('request.status', 'WaitingParts')
            ->assertJsonPath('request.postponeReason', $reason->localized_name);
    }

    public function test_completion_takes_the_action_from_the_list_with_optional_details(): void
    {
        $mr = $this->inProgressRequest();
        $action = RepairAction::where('name_en', 'Part replaced')->firstOrFail();

        $this->actingAs($this->user('tech1'))->post("/requests/{$mr->id}/complete", $this->completion())->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertSame(RequestStatus::Completed, $mr->status);
        $this->assertSame($action->id, $mr->repair_action_id);
        $this->assertSame($action->localized_name, $mr->resolution_notes);
    }

    public function test_technician_can_postpone_and_complete_leaving_every_field_empty(): void
    {
        $mr = $this->inProgressRequest();

        $this->actingAs($this->user('tech1'))->post("/requests/{$mr->id}/wait-parts")->assertSessionHasNoErrors();
        $this->assertSame(RequestStatus::WaitingParts, $mr->fresh()->status);
        $this->post("/requests/{$mr->id}/complete")->assertSessionHasNoErrors();
        $this->assertSame(RequestStatus::Completed, $mr->fresh()->status);

        $mobile = $this->inProgressRequest();
        $this->user('tech1')->forceFill(['api_token' => hash('sha256', 'tech1-token')])->save();
        $this->withToken('tech1-token');
        $this->postJson("/api/requests/{$mobile->id}/actions/wait-parts")->assertOk()->assertJsonPath('request.status', 'WaitingParts');
        $this->postJson("/api/requests/{$mobile->id}/complete")->assertOk()->assertJsonPath('request.status', 'Completed');
    }

    public function test_completion_details_are_appended_to_the_chosen_action(): void
    {
        $mr = $this->inProgressRequest();

        $this->actingAs($this->user('tech1'))->post("/requests/{$mr->id}/complete", $this->completion(['resolution_notes' => 'Fan motor']))
            ->assertSessionHasNoErrors();

        $this->assertSame(RepairAction::where('name_en', 'Part replaced')->firstOrFail()->localized_name.' — Fan motor', $mr->fresh()->resolution_notes);
    }

    public function test_technicians_cannot_enter_labor_cost_and_the_admin_records_it_later(): void
    {
        $mr = $this->inProgressRequest();

        $this->actingAs($this->user('tech1'))->get("/requests/{$mr->id}")->assertOk()->assertDontSee('name="cost_labor"', false);
        $this->post("/requests/{$mr->id}/complete", $this->completion(['cost_labor' => '40']))->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) $mr->fresh()->cost_labor);

        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/labor-cost", ['cost_labor' => '40'])->assertForbidden();
        $this->actingAs($this->user('admin'))->get("/requests/{$mr->id}")->assertOk()->assertSee(__('SetLaborCost'));
        $this->post("/requests/{$mr->id}/labor-cost", ['cost_labor' => '40'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(40.0, (float) $mr->fresh()->cost_labor);
    }

    public function test_one_tap_accept_and_start_have_no_note_box(): void
    {
        $mr = $this->inProgressRequest();
        $mr->update(['status' => RequestStatus::Assigned]);

        $html = $this->actingAs($this->user('tech1'))->get("/requests/{$mr->id}")->assertOk()->assertSee(__('AcceptAndStart'))->getContent();

        $this->assertMatchesRegularExpression('/id="acceptStartForm">(?:(?!<\/form>).)*<\/form>/s', $html);
        preg_match('/id="acceptStartForm">((?:(?!<\/form>).)*)<\/form>/s', $html, $form);
        $this->assertStringNotContainsString('<textarea', $form[1]);
    }

    public function test_request_on_equipment_belongs_to_the_equipment_department(): void
    {
        $equipment = Equipment::with('department')->firstOrFail();
        $otherDepartment = Department::whereKeyNot($equipment->department_id)->firstOrFail();

        $this->actingAs($this->user('admin'))->get('/requests/create')->assertOk()
            ->assertSee($equipment->name.' · '.$equipment->department->localized_name)
            ->assertSee('id="department_id" name="department_id" class="form-select" required data-search=', false)
            ->assertSee('js/select-search.js', false);
        $this->post('/requests', [
            'department_id' => $otherDepartment->id,
            'equipment_id' => $equipment->id,
            'description' => 'Not cooling',
            'priority_id' => Priority::default()->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($equipment->department_id, MaintenanceRequest::latest('id')->firstOrFail()->department_id);
    }

    public function test_department_manager_keeps_access_to_own_request_on_another_departments_equipment(): void
    {
        $manager = User::where('role', 'DepartmentManager')->firstOrFail();
        $equipment = Equipment::where('department_id', '!=', $manager->department_id)->firstOrFail();
        $mr = app(RequestWorkflow::class)->create($manager, $equipment, $equipment->department_id, 'Not cooling', Priority::default());

        $this->actingAs($manager)->get("/requests/{$mr->id}")->assertOk();
        $this->get('/requests')->assertOk()->assertSee($mr->request_number);
    }

    public function test_equipment_list_filters_by_department(): void
    {
        $equipment = Equipment::firstOrFail();
        $other = Equipment::where('department_id', '!=', $equipment->department_id)->firstOrFail();

        $this->actingAs($this->user('admin'))->get('/equipment?department_id='.$equipment->department_id)->assertOk()
            ->assertSee($equipment->code)
            ->assertDontSee($other->code)
            ->assertSee('department_id='.$equipment->department_id, false);

        $this->get('/equipment/labels?department_id='.$equipment->department_id)->assertOk()
            ->assertSee($equipment->code)
            ->assertDontSee($other->code);
    }

    public function test_existing_equipment_requests_move_to_the_equipment_department(): void
    {
        $equipment = Equipment::firstOrFail();
        $otherDepartment = Department::whereKeyNot($equipment->department_id)->firstOrFail();
        $mr = app(RequestWorkflow::class)->create($this->user('admin'), $equipment, $otherDepartment->id, 'Old request', Priority::default());
        $general = $this->inProgressRequest();
        $generalDepartment = $general->department_id;

        (require database_path('migrations/2026_11_29_000001_move_equipment_requests_to_equipment_department.php'))->up();

        $this->assertSame($equipment->department_id, $mr->fresh()->department_id);
        $this->assertSame($generalDepartment, $general->fresh()->department_id);
    }

    public function test_admin_manages_repair_actions_and_postpone_reasons(): void
    {
        $this->actingAs($this->user('admin'))->get('/repair-actions')->assertOk()->assertSee('Part replaced');
        $this->get('/postpone-reasons')->assertOk()->assertSee('Waiting for spare parts');
        $this->post('/postpone-reasons', ['name_en' => 'Waiting for gas', 'name_ar' => 'انتظار الغاز', 'is_active' => '1'])->assertRedirect();
        $this->assertDatabaseHas('postpone_reasons', ['name_en' => 'Waiting for gas']);
        $this->actingAs($this->user('tech1'))->get('/repair-actions')->assertForbidden();
    }
}
