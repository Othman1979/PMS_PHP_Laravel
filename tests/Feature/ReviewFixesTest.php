<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\RepairAction;
use App\Models\SparePart;
use App\Models\User;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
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

    private function newRequest(string $code = 'EQ-FRZ-001'): MaintenanceRequest
    {
        $this->actingAs($this->user('employee'))->post("/r/{$code}", ['description' => 'لا يعمل'])->assertRedirect();

        return MaintenanceRequest::latest('id')->firstOrFail();
    }

    /** @param  array<int, array{spare_part_id: int, quantity: int}>  $parts */
    private function runToCompletion(MaintenanceRequest $mr, string $labor, array $parts): void
    {
        $tech = $this->user('tech1');
        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/assign", ['technician_id' => $tech->id])->assertRedirect();
        $this->actingAs($tech)->post("/requests/{$mr->id}/accept")->assertRedirect();
        $this->post("/requests/{$mr->id}/start")->assertRedirect();
        $this->post("/requests/{$mr->id}/complete", [
            'fault_type_id' => FaultType::firstOrFail()->id,
            'fault_cause_id' => FaultCause::firstOrFail()->id,
            'resolution_notes' => 'تم',
            'repair_action_id' => RepairAction::query()->value('id'),
            'cost_labor' => $labor,
            'parts' => $parts,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_recompletion_after_not_resolved_keeps_parts_and_labor_costs(): void
    {
        $mr = $this->newRequest();
        $part = SparePart::firstOrFail();
        $stockBefore = $part->quantity;
        $partCost = 2 * (float) $part->unit_cost;

        $this->runToCompletion($mr, '10', [['spare_part_id' => $part->id, 'quantity' => 2]]);
        $this->actingAs($this->user('admin'))->post("/requests/{$mr->id}/labor-cost", ['cost_labor' => '10'])->assertRedirect();
        $this->actingAs($this->user('employee'))->post("/requests/{$mr->id}/confirm", ['resolved' => '0'])->assertRedirect();
        $this->assertSame(RequestStatus::Reopened, $mr->fresh()->status);

        $this->runToCompletion($mr, '5', []);

        $mr->refresh();
        $this->assertSame(RequestStatus::Completed, $mr->status);
        $this->assertEqualsWithDelta($partCost, (float) $mr->cost_parts, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $mr->cost_labor, 0.001);
        $this->assertEqualsWithDelta($partCost + 10.0, $mr->totalCost(), 0.001);
        $this->assertSame($stockBefore - 2, $part->fresh()->quantity);
    }

    public function test_transition_rejects_request_changed_by_someone_else(): void
    {
        $mr = $this->newRequest();
        $stale = MaintenanceRequest::findOrFail($mr->id);
        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/cancel", ['note' => 'duplicate request'])->assertRedirect();

        $this->expectException(ValidationException::class);
        app(RequestWorkflow::class)->transition($stale, RequestStatus::UnderReview, $this->user('coord'));
    }

    public function test_private_channels_admit_only_their_own_audience(): void
    {
        $mr = $this->newRequest();
        config(['broadcasting.default' => 'reverb']);
        require base_path('routes/channels.php');
        $auth = fn (string $username, string $channel) => $this->actingAs($this->user($username))
            ->postJson('/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '1.1']);

        $auth('coord', 'private-staff')->assertOk();
        $auth('employee', 'private-staff')->assertForbidden();
        $auth('kitchen', 'private-department.'.$mr->department_id)->assertOk();
        $auth('tech1', 'private-department.'.$mr->department_id)->assertForbidden();
        $auth('tech1', 'private-user.'.$this->user('employee')->id)->assertForbidden();
    }
}
