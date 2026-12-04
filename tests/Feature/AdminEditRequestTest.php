<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\MaintenanceRequest;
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
}
