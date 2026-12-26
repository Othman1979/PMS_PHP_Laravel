<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PreventiveMaintenancePlan;
use App\Models\Priority;
use App\Models\User;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminEditRequestTest extends TestCase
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

    private function newRequest(): MaintenanceRequest
    {
        $employee = $this->user('employee');

        return app(RequestWorkflow::class)->create($employee, null, $employee->department_id,
            'Sink leaking', Priority::default(), location: 'Kitchen');
    }

    /** @return array<string, mixed> */
    private function payload(MaintenanceRequest $mr, array $overrides = []): array
    {
        return [
            'status' => $mr->status->value,
            'department_id' => $mr->department_id,
            'equipment_id' => $mr->equipment_id,
            'location' => $mr->location,
            'description' => $mr->description,
            'priority_id' => $mr->priority_id,
            'loaded_at' => $mr->updated_at->format('Y-m-d H:i:s'),
            ...$overrides,
        ];
    }

    public function test_only_admin_sees_and_uses_the_edit_screen(): void
    {
        $mr = $this->newRequest();

        $this->actingAs($this->user('admin'))->get("/requests/{$mr->id}")->assertOk()->assertSee(route('requests.edit', $mr));
        $this->actingAs($this->user('admin'))->get("/requests/{$mr->id}/edit")->assertOk()->assertSee('Sink leaking');

        foreach (['coord', 'employee', 'tech1'] as $username) {
            $this->actingAs($this->user($username))->get("/requests/{$mr->id}")->assertDontSee(route('requests.edit', $mr));
            $this->actingAs($this->user($username))->get("/requests/{$mr->id}/edit")->assertForbidden();
            $this->actingAs($this->user($username))->put("/requests/{$mr->id}", $this->payload($mr, ['description' => 'Hacked']))->assertForbidden();
        }
        $this->assertSame('Sink leaking', $mr->fresh()->description);
    }

    public function test_admin_edits_a_closed_request_and_keeps_its_due_time(): void
    {
        $mr = $this->newRequest();
        $mr->forceFill(['status' => RequestStatus::Closed, 'closed_at' => now(), 'archived_at' => now(), 'due_at' => now()->addHours(4)])->save();
        $due = $mr->due_at->format('Y-m-d H:i:s');
        $department = Department::query()->whereKeyNot($mr->department_id)->firstOrFail();
        $priority = Priority::query()->whereKeyNot($mr->priority_id)->firstOrFail();

        $this->actingAs($this->user('admin'))->put("/requests/{$mr->id}", $this->payload($mr, [
            'description' => 'Sink pipe replaced',
            'department_id' => $department->id,
            'priority_id' => $priority->id,
            'technician_notes' => 'Checked twice',
        ]))->assertRedirect(route('requests.show', $mr))->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertSame('Sink pipe replaced', $mr->description);
        $this->assertSame($department->id, $mr->department_id);
        $this->assertSame($priority->id, $mr->priority_id);
        $this->assertSame('Checked twice', $mr->technician_notes);
        $this->assertSame(RequestStatus::Closed, $mr->status);
        $this->assertSame($due, $mr->due_at->format('Y-m-d H:i:s'));
        $this->assertTrue(ActivityLog::where('action', 'request_edited')->where('subject_id', $mr->id)->exists());
        $this->assertNotNull($mr->timeline()->latest('id')->first()->note);
    }

    public function test_admin_sets_any_status_directly(): void
    {
        $mr = $this->newRequest();
        $mr->forceFill(['status' => RequestStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'Duplicate', 'archived_at' => now()])->save();

        $this->actingAs($this->user('admin'))->put("/requests/{$mr->id}", $this->payload($mr, ['status' => 'InProgress']))
            ->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertSame(RequestStatus::InProgress, $mr->status);
        $this->assertNull($mr->archived_at);
        $this->assertNull($mr->cancelled_at);
        $this->assertNull($mr->cancel_reason);
        $last = $mr->timeline()->latest('id')->first();
        $this->assertSame(RequestStatus::Cancelled, $last->status_from);
        $this->assertSame(RequestStatus::InProgress, $last->status_to);

        $this->actingAs($this->user('admin'))->put("/requests/{$mr->id}", $this->payload($mr, ['status' => 'Completed']))
            ->assertSessionHasNoErrors();
        $this->assertNotNull($mr->fresh()->completed_at);
    }

    public function test_saving_without_changes_adds_nothing_to_the_history(): void
    {
        $mr = $this->newRequest();
        $entries = $mr->timeline()->count();

        $this->actingAs($this->user('admin'))->put("/requests/{$mr->id}", $this->payload($mr))->assertRedirect();

        $this->assertSame($entries, $mr->timeline()->count());
    }

    public function test_a_form_opened_before_another_change_is_not_saved(): void
    {
        $mr = $this->newRequest();
        $stale = $this->payload($mr, ['description' => 'Old form']);
        $this->travel(5)->seconds();
        $mr->forceFill(['status' => RequestStatus::Completed, 'resolution_notes' => 'Fixed by tech'])->save();

        $this->actingAs($this->user('admin'))->put("/requests/{$mr->id}", $stale)
            ->assertRedirect(route('requests.edit', $mr))->assertSessionHasErrors('loaded_at');

        $mr->refresh();
        $this->assertSame(RequestStatus::Completed, $mr->status);
        $this->assertSame('Fixed by tech', $mr->resolution_notes);
        $this->assertSame('Sink leaking', $mr->description);
    }

    public function test_a_stale_form_that_fails_validation_keeps_its_original_version(): void
    {
        $mr = $this->newRequest();
        $stale = $this->payload($mr, ['description' => '']);
        $this->travel(5)->seconds();
        $mr->forceFill(['status' => RequestStatus::Completed, 'resolution_notes' => 'Fixed by tech'])->save();
        $admin = $this->user('admin');

        $this->actingAs($admin)->from(route('requests.edit', $mr))->put("/requests/{$mr->id}", $stale)
            ->assertSessionHasErrors('description');

        $this->actingAs($admin)->get(route('requests.edit', $mr))
            ->assertSee('value="'.$stale['loaded_at'].'"', false);

        $this->actingAs($admin)->put("/requests/{$mr->id}", array_merge($stale, ['description' => 'Retry']))
            ->assertSessionHasErrors('loaded_at');
        $this->assertSame(RequestStatus::Completed, $mr->refresh()->status);
    }

    public function test_changing_the_equipment_drops_the_old_release_sign_off_and_plan(): void
    {
        $mr = $this->newRequest();
        $equipment = Equipment::query()->where('food_contact', true)->firstOrFail();
        $plan = PreventiveMaintenancePlan::query()->firstOrFail();
        $mr->forceFill(['status' => RequestStatus::Completed, 'released_at' => now(), 'released_by_id' => $this->user('admin')->id,
            'is_preventive' => true, 'preventive_maintenance_plan_id' => $plan->id])->save();

        $this->actingAs($this->user('admin'))->put("/requests/{$mr->id}", $this->payload($mr->fresh(), ['equipment_id' => $equipment->id]))
            ->assertSessionHasNoErrors();

        $mr->refresh();
        $this->assertSame($equipment->id, $mr->equipment_id);
        $this->assertNull($mr->released_at);
        $this->assertNull($mr->released_by_id);
        $this->assertNull($mr->preventive_maintenance_plan_id);
    }
}
