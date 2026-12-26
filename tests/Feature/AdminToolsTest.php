<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\RepairAction;
use App\Models\Setting;
use App\Models\SparePart;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AdminToolsTest extends TestCase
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
        $this->actingAs($this->user('employee'))->post('/r/EQ-FRZ-001', ['description' => 'لا يعمل'])->assertRedirect();

        return MaintenanceRequest::latest('id')->firstOrFail();
    }

    public function test_backup_download_is_a_restorable_sql_dump(): void
    {
        $response = $this->actingAs($this->user('admin'))->post('/settings/backup');

        $response->assertOk()->assertDownload();
        $sql = gzdecode($response->streamedContent());
        $users = DB::connection()->getQueryGrammar()->wrapTable('users');
        $equipment = DB::connection()->getQueryGrammar()->wrapTable('equipment');
        $this->assertStringContainsString("DROP TABLE IF EXISTS {$users};", $sql);
        $this->assertStringContainsString("CREATE TABLE {$users}", $sql);
        $this->assertStringContainsString("INSERT INTO {$users}", $sql);
        $this->assertStringContainsString("INSERT INTO {$equipment}", $sql);
        $this->assertStringContainsString('EQ-FRZ-001', $sql);
        $this->assertDatabaseHas('activity_logs', ['action' => 'backup_downloaded']);
    }

    public function test_bulk_assign_and_close_skip_ineligible_rows(): void
    {
        $a = $this->newRequest();
        $b = $this->newRequest();
        $coord = $this->user('coord');
        $tech = $this->user('tech1');
        $this->actingAs($coord)->post("/requests/{$b->id}/cancel", ['note' => 'duplicate request'])->assertRedirect();

        $this->actingAs($coord)->post('/requests/bulk', ['action' => 'assign', 'ids' => [$a->id, $b->id], 'technician_id' => $tech->id])
            ->assertRedirect('/requests')
            ->assertSessionHas('ok', __('BulkDone', ['count' => 1, 'skipped' => 1]));

        $this->assertSame(RequestStatus::Assigned, $a->fresh()->status);
        $this->assertSame($tech->id, $a->fresh()->assigned_technician_id);
        $this->assertSame(RequestStatus::Cancelled, $b->fresh()->status);

        $this->actingAs($tech)->post("/requests/{$a->id}/accept-start")->assertRedirect();
        $this->actingAs($tech)->post("/requests/{$a->id}/complete", [
            'fault_type_id' => FaultType::firstOrFail()->id,
            'fault_cause_id' => FaultCause::firstOrFail()->id,
            'resolution_notes' => 'done',
            'repair_action_id' => RepairAction::query()->value('id'),
            'cost_labor' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($coord)->post('/requests/bulk', ['action' => 'close', 'ids' => [$a->id]])->assertRedirect();
        $this->assertSame(RequestStatus::Closed, $a->fresh()->status);
    }

    public function test_admin_reset_clears_data_but_keeps_users_and_company_settings(): void
    {
        $publicPath = storage_path('framework/testing/reset-public');
        File::ensureDirectoryExists($publicPath.'/uploads/equipment');
        File::put($publicPath.'/uploads/equipment/photo.jpg', 'x');

        $this->newRequest();
        Setting::set(Setting::BACKUP_KEEP, '9');
        $admin = $this->user('admin');
        $users = User::count();
        $departments = Department::count();
        $priorities = Priority::count();
        $checklists = DB::table('checklists')->count();
        $this->assertGreaterThan(0, Equipment::count());

        $this->actingAs($this->user('coord'))->post('/settings/reset-data', ['password' => '1234'])->assertForbidden();
        $this->actingAs($admin)->post('/settings/reset-data', ['password' => 'wrong'])->assertSessionHasErrorsIn('reset', 'password');
        $this->assertGreaterThan(0, MaintenanceRequest::count());

        $originalPublicPath = public_path();
        $this->app->usePublicPath($publicPath);
        $this->actingAs($admin)->post('/settings/reset-data', ['password' => '1234'])->assertRedirect('/settings');
        $this->app->usePublicPath($originalPublicPath);

        $this->assertSame(0, MaintenanceRequest::count());
        $this->assertSame(0, Equipment::count());
        $this->assertSame(0, SparePart::count());
        $this->assertSame(0, DB::table('request_technicians')->count());
        $this->assertSame(0, DB::table('user_notifications')->count());
        $this->assertSame($users, User::count());
        $this->assertSame($departments, Department::count());
        $this->assertSame($priorities, Priority::count());
        $this->assertSame($checklists, DB::table('checklists')->count());
        $this->assertSame('9', Setting::get(Setting::BACKUP_KEEP));
        $this->assertSame(1, ActivityLog::count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'data_reset', 'user_id' => $admin->id]);
        $this->assertDirectoryDoesNotExist($publicPath.'/uploads');

        File::deleteDirectory($publicPath);
    }
}
