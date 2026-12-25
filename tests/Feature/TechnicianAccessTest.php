<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianAccessTest extends TestCase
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

    private function technician(): User
    {
        return $this->user('tech1');
    }

    public function test_technician_cannot_browse_equipment_or_admin_screens(): void
    {
        $this->actingAs($this->technician())->get('/equipment')->assertForbidden();
        $this->actingAs($this->technician())->get('/parts')->assertForbidden();
        $this->actingAs($this->technician())->get('/reports')->assertForbidden();
        $this->actingAs($this->technician())->get('/pm')->assertForbidden();
        $this->actingAs($this->technician())->get('/dashboard/stats')->assertForbidden();
    }

    public function test_technician_cannot_create_requests(): void
    {
        $this->actingAs($this->technician())->post('/requests', [
            'department_id' => Department::firstOrFail()->id,
            'description' => 'x',
            'priority_id' => Priority::firstOrFail()->id,
        ])->assertForbidden();
        $this->assertSame(0, MaintenanceRequest::count());
    }

    public function test_technician_sees_only_assigned_requests(): void
    {
        $this->actingAs($this->user('employee'))->post('/r/EQ-FRZ-001', ['description' => 'leak'])->assertRedirect();
        $this->actingAs($this->user('employee'))->post('/r/EQ-POS-001', ['description' => 'broken'])->assertRedirect();
        $assigned = MaintenanceRequest::orderBy('id')->firstOrFail();
        $unassigned = MaintenanceRequest::orderByDesc('id')->firstOrFail();

        $tech = $this->technician();
        $this->actingAs($this->user('coord'))->post("/requests/{$assigned->id}/assign", ['technician_id' => $tech->id])->assertRedirect();

        // Other technicians can't touch it either.
        $this->actingAs($this->user('tech2'))->get("/requests/{$assigned->id}")->assertForbidden();

        $this->actingAs($tech)->get("/requests/{$unassigned->id}")->assertForbidden();
        $this->actingAs($tech)->post("/requests/{$unassigned->id}/comment", ['note' => 'x'])->assertForbidden();
        $this->actingAs($tech)->post("/requests/{$unassigned->id}/accept")->assertForbidden();

        $this->actingAs($tech)->get("/requests/{$assigned->id}")->assertOk()
            ->assertSee($assigned->request_number)
            ->assertSee(route('requests.accept', $assigned), false)
            ->assertDontSee(route('equipment.show', $assigned->equipment), false)
            ->assertSee(__('AcceptAndStart'));

        $this->get('/requests/mine')->assertOk()
            ->assertSee($assigned->request_number)
            ->assertDontSee($unassigned->request_number);
    }
}
