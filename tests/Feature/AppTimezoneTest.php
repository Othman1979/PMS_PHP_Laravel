<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\User;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AppTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    private function newRequest(): MaintenanceRequest
    {
        $employee = User::where('username', 'employee')->firstOrFail();

        return app(RequestWorkflow::class)->create($employee, null, $employee->department_id, 'Fryer not heating', Priority::default(), location: 'Kitchen');
    }

    public function test_request_times_are_saved_in_jordan_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 07:15:00', 'UTC'));

        $request = $this->newRequest();

        $this->assertSame('Asia/Amman', config('app.timezone'));
        $this->assertSame('2026-12-03 10:15:00', DB::table('maintenance_requests')->where('id', $request->id)->value('created_at'));
    }

    public function test_migration_moves_existing_utc_times_to_jordan_time(): void
    {
        $request = $this->newRequest();
        DB::table('maintenance_requests')->where('id', $request->id)->update(['created_at' => '2026-12-03 07:15:00', 'completed_at' => null]);

        (require database_path('migrations/2026_12_03_000000_shift_stored_times_from_utc_to_amman.php'))->up();

        $row = DB::table('maintenance_requests')->where('id', $request->id)->first();
        $this->assertSame('2026-12-03 10:15:00', $row->created_at);
        $this->assertNull($row->completed_at);
    }

    public function test_follow_up_stays_due_at_the_end_of_the_agreed_day(): void
    {
        $original = $this->newRequest();
        $followUp = $this->newRequest();
        $olderFollowUp = $this->newRequest();
        DB::table('maintenance_requests')->where('id', $original->id)->update(['permanent_repair_due' => '2026-12-09']);
        DB::table('maintenance_requests')->where('id', $followUp->id)->update(['follow_up_of_id' => $original->id, 'due_at' => '2026-12-09 23:59:59']);
        DB::table('maintenance_requests')->where('id', $olderFollowUp->id)->update(['follow_up_of_id' => $original->id, 'due_at' => '2026-12-05 23:59:59']);

        (require database_path('migrations/2026_12_03_000000_shift_stored_times_from_utc_to_amman.php'))->up();
        (require database_path('migrations/2026_12_03_000001_restore_follow_up_due_times_to_end_of_agreed_day.php'))->up();

        $this->assertSame('2026-12-09 23:59:59', DB::table('maintenance_requests')->where('id', $followUp->id)->value('due_at'));
        $this->assertSame('2026-12-05 23:59:59', DB::table('maintenance_requests')->where('id', $olderFollowUp->id)->value('due_at'));
    }

    public function test_migration_does_not_shift_when_the_app_stays_on_utc(): void
    {
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');
        $request = $this->newRequest();
        DB::table('maintenance_requests')->where('id', $request->id)->update(['created_at' => '2026-12-03 07:15:00']);

        (require database_path('migrations/2026_12_03_000000_shift_stored_times_from_utc_to_amman.php'))->up();

        $this->assertSame('2026-12-03 07:15:00', DB::table('maintenance_requests')->where('id', $request->id)->value('created_at'));
    }

    public function test_live_changes_accept_a_utc_since_value(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 10:15:00', 'Asia/Amman'));
        $request = $this->newRequest();
        $admin = User::where('username', 'admin')->firstOrFail();

        $this->actingAs($admin)->getJson('/live/changes?since='.urlencode('2026-12-03T07:14:00.000Z'))
            ->assertOk()->assertJsonFragment(['ids' => [$request->id]]);

        $this->actingAs($admin)->getJson('/live/changes?since='.urlencode('2026-12-03T07:16:00.000Z'))
            ->assertOk()->assertJsonFragment(['ids' => []]);
    }
}
