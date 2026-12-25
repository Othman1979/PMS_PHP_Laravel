<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\MaintenanceRequest;
use App\Models\SparePart;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneRequestDetailsTest extends TestCase
{
    use RefreshDatabase;

    private MaintenanceRequest $mr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->user('tech1')->forceFill(['api_token' => hash('sha256', 'tech1')])->save();
        $this->actingAs($this->user('employee'))->post('/r/EQ-POS-001', ['description' => 'Screen is black'])->assertRedirect();
        $this->mr = MaintenanceRequest::latest('id')->firstOrFail();
        $this->assignToTech1();
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function assignToTech1(): void
    {
        $this->actingAs($this->user('coord'))->post("/requests/{$this->mr->id}/assign", ['technician_id' => $this->user('tech1')->id])->assertSessionHasNoErrors();
    }

    private function finishAsTech1(): void
    {
        $this->actingAs($this->user('tech1'))->post("/requests/{$this->mr->id}/accept-start");
        $this->post("/requests/{$this->mr->id}/complete")->assertSessionHasNoErrors();
    }

    public function test_request_sent_back_as_not_resolved_is_marked_reopened_until_it_is_accepted(): void
    {
        $this->withToken('tech1')->getJson('/api/tasks')->assertJsonPath('tasks.0.isReopened', false);

        $this->finishAsTech1();
        $this->actingAs($this->user('employee'))->post("/requests/{$this->mr->id}/confirm", ['resolved' => '0']);
        $this->assertSame(RequestStatus::Reopened, $this->mr->fresh()->status);
        $this->assignToTech1();

        $this->withToken('tech1')->getJson('/api/tasks')->assertJsonPath('tasks.0.isReopened', true);
        $this->getJson("/api/requests/{$this->mr->id}")->assertJsonPath('request.isReopened', true);
        $this->postJson("/api/requests/{$this->mr->id}/actions/accept")->assertJsonPath('request.isReopened', false);
    }

    public function test_request_reopened_by_the_coordinator_is_not_marked_as_sent_back(): void
    {
        $this->finishAsTech1();
        $this->actingAs($this->user('employee'))->post("/requests/{$this->mr->id}/confirm", ['resolved' => '1']);
        $this->actingAs($this->user('admin'))->post("/requests/{$this->mr->id}/reopen");
        $this->assignToTech1();

        $this->withToken('tech1')->getJson('/api/tasks')->assertJsonPath('tasks.0.isReopened', false);
    }

    public function test_spare_parts_include_their_part_number(): void
    {
        $part = SparePart::query()->where('quantity', '>', 0)->orderBy('name')->firstOrFail();
        $part->update(['part_number' => 'PN-77']);

        $this->withToken('tech1')->getJson("/api/requests/{$this->mr->id}")
            ->assertJsonPath('request.spareParts.0', ['id' => $part->id, 'name' => $part->name, 'part_number' => 'PN-77', 'quantity' => $part->quantity, 'unit_cost' => $part->unit_cost]);
    }
}
