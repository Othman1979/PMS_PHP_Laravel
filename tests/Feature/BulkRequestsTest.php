<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Models\UserGroup;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BulkRequestsTest extends TestCase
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

    private function newRequest(RequestStatus $status = RequestStatus::New): MaintenanceRequest
    {
        $this->actingAs($this->user('employee'))->post('/r/EQ-POS-001', ['description' => 'Screen is black'])->assertRedirect();
        $mr = MaintenanceRequest::latest('id')->firstOrFail();
        $mr->update(['status' => $status]);

        return $mr;
    }

    private function managerWith(Permission ...$permissions): User
    {
        $manager = User::factory()->create(['role' => Role::DepartmentManager, 'department_id' => Department::where('name_en', 'Bar')->value('id')]);
        $group = UserGroup::create(['name_ar' => 'مخصصة', 'name_en' => 'Custom']);
        $group->syncPermissions(array_map(fn (Permission $permission) => $permission->value, $permissions));
        $manager->groups()->sync([$group->id]);

        return $manager;
    }

    public function test_bulk_close_needs_the_close_permission(): void
    {
        $mr = $this->newRequest(RequestStatus::Completed);
        $manager = $this->managerWith(Permission::RequestsAssign, Permission::RequestsViewAll);

        $this->actingAs($manager)->post('/requests/bulk', ['action' => 'close', 'ids' => [$mr->id]])->assertForbidden();

        $this->assertSame(RequestStatus::Completed, $mr->fresh()->status);
    }

    public function test_bulk_assign_skips_a_request_changed_meanwhile_and_continues(): void
    {
        [$first, $changed, $last] = [$this->newRequest(), $this->newRequest(), $this->newRequest()];
        MaintenanceRequest::updated(function (MaintenanceRequest $mr) use ($first, $changed) {
            if ($mr->is($first) && $mr->status === RequestStatus::Assigned) {
                DB::table('maintenance_requests')->where('id', $changed->id)->update(['status' => RequestStatus::Cancelled]);
            }
        });

        $this->actingAs($this->user('coord'))->post('/requests/bulk', [
            'action' => 'assign', 'ids' => [$first->id, $changed->id, $last->id], 'technician_id' => $this->user('tech1')->id,
        ])->assertRedirect(route('requests.index'))->assertSessionHas('ok', __('BulkDone', ['count' => 2, 'skipped' => 1]));

        $this->assertSame(RequestStatus::Assigned, $first->fresh()->status);
        $this->assertSame(RequestStatus::Cancelled, $changed->fresh()->status);
        $this->assertSame(RequestStatus::Assigned, $last->fresh()->status);
    }

    /** @return array<string, array{string, RequestStatus, array<string, mixed>}> */
    public static function actionsOnOneRequest(): array
    {
        return [
            'review' => ['review', RequestStatus::New, []],
            'assign' => ['assign', RequestStatus::New, []],
            'team' => ['team', RequestStatus::New, []],
            'close' => ['close', RequestStatus::Completed, []],
            'food safety decision' => ['food-safety', RequestStatus::New, ['food_safety_decision' => 'Discard']],
            'cancel' => ['cancel', RequestStatus::New, ['note' => 'Duplicate']],
            'reopen' => ['reopen', RequestStatus::Closed, []],
        ];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('actionsOnOneRequest')]
    public function test_a_request_hidden_from_the_user_cannot_be_changed(string $action, RequestStatus $status, array $data): void
    {
        $mr = $this->newRequest($status);
        $manager = $this->managerWith(Permission::RequestsReview, Permission::RequestsAssign, Permission::RequestsClose,
            Permission::RequestsCancel, Permission::RequestsReopen, Permission::RequestsFoodSafety);

        $this->actingAs($manager)->post("/requests/{$mr->id}/{$action}", $data + ['technician_id' => $this->user('tech1')->id])->assertForbidden();

        $this->assertSame($status, $mr->fresh()->status);
    }
}
