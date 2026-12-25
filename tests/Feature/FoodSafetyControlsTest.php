<?php

namespace Tests\Feature;

use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\RepairAction;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoodSafetyControlsTest extends TestCase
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

    /** The demo oven: food-contact, critical, CCP, measuring device with expired calibration. */
    private function oven(): Equipment
    {
        return Equipment::where('code', 'EQ-OVN-001')->firstOrFail();
    }

    private function requestOn(Equipment $equipment, array $extra = []): MaintenanceRequest
    {
        $this->actingAs($this->user('employee'))->post('/r/'.$equipment->code, ['description' => 'عطل', ...$extra])->assertRedirect();

        return MaintenanceRequest::latest('id')->firstOrFail();
    }

    private function bringToInProgress(MaintenanceRequest $mr): User
    {
        $tech = $this->user('tech2');
        $mr->update(['status' => RequestStatus::InProgress, 'assigned_technician_id' => $tech->id]);

        return $tech;
    }

    private function completionPayload(array $extra = []): array
    {
        return [
            'fault_type_id' => FaultType::firstOrFail()->id,
            'fault_cause_id' => FaultCause::firstOrFail()->id,
            'resolution_notes' => 'تم الإصلاح',
            'repair_action_id' => RepairAction::query()->value('id'),
            ...$extra,
        ];
    }

    public function test_request_on_ccp_equipment_is_escalated_and_food_safety_officer_notified(): void
    {
        $normal = Priority::where('is_default', true)->firstOrFail();
        $critical = Priority::criticalForFoodSafety();
        $this->assertNotSame($normal->id, $critical->id);

        $mr = $this->requestOn($this->oven(), ['priority_id' => $normal->id]);

        $this->assertTrue($mr->food_safety_impact);
        $this->assertSame($critical->id, $mr->priority_id);
        $this->assertTrue(UserNotification::where('user_id', $this->user('foodsafety')->id)->exists());
        $this->assertDatabaseHas('request_timelines', ['request_id' => $mr->id, 'note' => str_replace('{0}', $normal->label(), __('FoodSafetyEscalatedNote'))]);

        $this->actingAs($this->user('admin'))->get('/requests?food_safety=1')->assertOk()->assertSee($mr->request_number);
        Setting::set(Setting::DASHBOARD_WIDGETS, 'food_safety');
        $this->get('/')->assertOk()->assertSee(__('OpenFoodSafetyFaults'));
    }

    public function test_food_safety_decision_is_restricted_to_food_safety_roles(): void
    {
        $mr = $this->requestOn($this->oven());
        $payload = ['affected_product' => 'دجاج', 'food_safety_decision' => 'إتلاف الدفعة'];

        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/food-safety", $payload)->assertForbidden();
        $this->actingAs($this->user('foodsafety'))->post("/requests/{$mr->id}/food-safety", $payload)->assertRedirect()->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertSame('دجاج', $mr->affected_product);
        $this->assertSame('إتلاف الدفعة', $mr->food_safety_decision);
        $this->assertDatabaseHas('activity_logs', ['action' => 'food_safety_decision', 'subject_id' => $mr->id]);
    }

    public function test_food_contact_equipment_cannot_be_closed_before_release_checklist_is_signed(): void
    {
        $mr = $this->requestOn($this->oven());
        $tech = $this->bringToInProgress($mr);
        $this->actingAs($tech)->post("/requests/{$mr->id}/complete", $this->completionPayload())->assertSessionHasNoErrors();
        $this->assertSame(RequestStatus::Completed, $mr->fresh()->status);

        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/close")->assertSessionHasErrors('release');
        $this->assertSame(RequestStatus::Completed, $mr->fresh()->status);

        $all = array_fill_keys(MaintenanceRequest::RELEASE_CHECKLIST, '1');
        $this->actingAs($tech)->post("/requests/{$mr->id}/release", ['release' => $all])->assertForbidden();
        $this->actingAs($this->user('foodsafety'))->post("/requests/{$mr->id}/release", ['release' => [...$all, 'sanitized' => '0']])
            ->assertSessionHasErrors('release');
        $this->post("/requests/{$mr->id}/release", ['release' => $all, 'release_notes' => 'حرارة 180 ضمن الحد'])->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertNotNull($mr->released_at);
        $this->assertSame($this->user('foodsafety')->id, $mr->released_by_id);
        $this->assertSame(['tools_removed', 'cleaned', 'sanitized', 'function_checked'], array_keys(array_filter($mr->release_checklist)));
        $this->assertDatabaseHas('activity_logs', ['action' => 'request_released', 'subject_id' => $mr->id]);

        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/close")->assertSessionHasNoErrors();
        $this->assertSame(RequestStatus::Closed, $mr->fresh()->status);
    }

    public function test_temporary_repair_requires_due_date_and_opens_follow_up_request(): void
    {
        $mr = $this->requestOn($this->oven());
        $tech = $this->bringToInProgress($mr);

        $this->actingAs($tech)->post("/requests/{$mr->id}/complete", $this->completionPayload(['is_temporary_repair' => '1']))
            ->assertSessionHasErrors('permanent_repair_due');

        $due = today()->addDays(7)->toDateString();
        $this->post("/requests/{$mr->id}/complete", $this->completionPayload(['is_temporary_repair' => '1', 'permanent_repair_due' => $due, 'cost_labor' => '25']))
            ->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertSame(RequestStatus::Completed, $mr->status);
        $this->assertTrue($mr->is_temporary_repair);
        $this->assertSame($due, $mr->permanent_repair_due->toDateString());
        $this->assertSame(0.0, (float) $mr->cost_labor);
        $this->assertSame(EquipmentStatus::WorkingWithIssues, $mr->equipment->fresh()->status);

        $followUp = $mr->followUps()->firstOrFail();
        $this->assertSame(RequestStatus::New, $followUp->status);
        $this->assertSame($mr->equipment_id, $followUp->equipment_id);
        $this->assertTrue($followUp->food_safety_impact);
        $this->assertSame($due, $followUp->due_at->toDateString());
        $this->assertTrue($mr->hasOpenFollowUp());

        $this->actingAs($this->user('admin'))->get("/requests/{$mr->id}")->assertOk()->assertSee($followUp->request_number);
    }
}
