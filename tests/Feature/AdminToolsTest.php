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

    public function test_admin_can_view_and_save_general_settings(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/settings')->assertOk()->assertSee(__('AutoAssign'));
        $this->actingAs($admin)->put('/settings', ['auto_assign' => '1', 'backup_keep' => 7, 'archive_days' => 45])->assertRedirect('/settings');

        $this->assertTrue(Setting::bool(Setting::AUTO_ASSIGN));
        $this->assertFalse(Setting::bool(Setting::ESCALATE_OVERDUE, true));
        $this->assertSame('7', Setting::get(Setting::BACKUP_KEEP));
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings_updated', 'user_id' => $admin->id]);
    }

    public function test_settings_pages_are_admin_only(): void
    {
        $this->actingAs($this->user('coord'))->get('/settings')->assertForbidden();
        $this->actingAs($this->user('coord'))->get('/settings/activity')->assertForbidden();
        $this->actingAs($this->user('tech1'))->post('/settings/backup')->assertForbidden();
    }

    public function test_backup_download_is_a_restorable_sql_dump(): void
    {
        $response = $this->actingAs($this->user('admin'))->post('/settings/backup');

        $response->assertOk()->assertDownload();
        $sql = $response->streamedContent();
        $users = DB::connection()->getQueryGrammar()->wrapTable('users');
        $equipment = DB::connection()->getQueryGrammar()->wrapTable('equipment');
        $this->assertStringContainsString("DROP TABLE IF EXISTS {$users};", $sql);
        $this->assertStringContainsString("CREATE TABLE {$users}", $sql);
        $this->assertStringContainsString("INSERT INTO {$users}", $sql);
        $this->assertStringContainsString("INSERT INTO {$equipment}", $sql);
        $this->assertStringContainsString('EQ-FRZ-001', $sql);
        $this->assertDatabaseHas('activity_logs', ['action' => 'backup_downloaded']);
    }

    public function test_backup_command_writes_file_and_prunes_old_ones(): void
    {
        $dir = storage_path('app/backups');
        if (is_dir($dir)) {
            foreach (glob($dir.'/cmms-backup-*.sql') ?: [] as $f) {
                unlink($f);
            }
        }
        Setting::set(Setting::BACKUP_KEEP, '1');
        @mkdir($dir, 0775, true);
        touch($dir.'/cmms-backup-20200101-0000.sql', strtotime('2020-01-01'));

        $this->artisan('cmms:backup')->assertSuccessful();

        $files = glob($dir.'/cmms-backup-*.sql');
        $this->assertCount(1, $files);
        $this->assertFileDoesNotExist($dir.'/cmms-backup-20200101-0000.sql');
        $this->assertStringContainsString('CREATE TABLE', file_get_contents($files[0]));
        unlink($files[0]);
    }

    public function test_activity_log_records_login_logout_and_request_lifecycle(): void
    {
        $this->post('/login', ['username' => 'admin', 'password' => 'wrong'])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'admin', 'password' => '1234'])->assertRedirect();
        $admin = $this->user('admin');
        $this->assertDatabaseHas('activity_logs', ['action' => 'login_failed', 'description' => 'admin']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'login', 'user_id' => $admin->id]);

        $mr = $this->newRequest();
        $this->assertDatabaseHas('activity_logs', ['action' => 'request_created', 'subject_id' => $mr->id, 'user_id' => $this->user('employee')->id]);

        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/cancel", ['note' => 'duplicate request'])->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['action' => 'request_transition', 'subject_id' => $mr->id, 'description' => $mr->request_number.': New → Cancelled']);

        $this->actingAs($admin)->post('/logout')->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['action' => 'logout', 'user_id' => $admin->id]);

        $this->actingAs($admin)->get('/settings/activity?action=request_transition')
            ->assertOk()->assertSee(__('Activity_request_transition'))->assertSee($mr->request_number);
        $this->assertNotNull(ActivityLog::query()->where('action', 'request_transition')->first()?->subjectUrl());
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

    public function test_bulk_actions_require_manager_and_technician_for_assign(): void
    {
        $mr = $this->newRequest();
        $this->actingAs($this->user('tech1'))->post('/requests/bulk', ['action' => 'cancel', 'ids' => [$mr->id]])->assertForbidden();
        $this->actingAs($this->user('coord'))->post('/requests/bulk', ['action' => 'assign', 'ids' => [$mr->id]])->assertSessionHasErrors('technician_id');
    }

    public function test_dashboard_renders_charts_and_offline_page_is_served(): void
    {
        $this->newRequest();
        Setting::set(Setting::DASHBOARD_WIDGETS, implode(',', Setting::WIDGETS));
        $this->actingAs($this->user('admin'))->get('/')->assertOk()
            ->assertSee('chartTrend')->assertSee('lib/chartjs/chart.umd.js')->assertSee(__('AgingOpenRequests'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertStringContainsString("OFFLINE_URL = '/offline.html'", file_get_contents(public_path('sw.js')));
    }

    public function test_cancel_and_reopen_are_limited_to_staff_and_the_filing_employee(): void
    {
        $mr = $this->newRequest();

        $this->actingAs($this->user('tech1'))->post("/requests/{$mr->id}/cancel", ['note' => 'duplicate request'])->assertForbidden();
        $this->actingAs($this->user('kitchen'))->post("/requests/{$mr->id}/cancel", ['note' => 'duplicate request'])->assertForbidden();
        $this->assertNotSame(RequestStatus::Cancelled, $mr->fresh()->status);

        $this->actingAs($this->user('employee'))->post("/requests/{$mr->id}/cancel", ['note' => 'duplicate request'])->assertRedirect();
        $this->assertSame(RequestStatus::Cancelled, $mr->fresh()->status);

        $closed = $this->newRequest();
        $closed->forceFill(['status' => RequestStatus::Closed, 'closed_at' => now()])->save();
        $this->actingAs($this->user('tech1'))->post("/requests/{$closed->id}/reopen")->assertForbidden();
        $this->actingAs($this->user('coord'))->post("/requests/{$closed->id}/reopen")->assertRedirect();
        $this->assertSame(RequestStatus::Reopened, $closed->fresh()->status);
    }

    public function test_technician_cannot_cancel_a_request_they_filed(): void
    {
        $mr = $this->newRequest();
        $mr->forceFill(['created_by_id' => $this->user('tech1')->id])->save();

        $this->actingAs($this->user('tech1'))->post("/requests/{$mr->id}/cancel", ['note' => 'duplicate request'])->assertForbidden();
        $this->actingAs($this->user('tech1'))->get("/requests/{$mr->id}")->assertDontSee('/requests/'.$mr->id.'/cancel');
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
