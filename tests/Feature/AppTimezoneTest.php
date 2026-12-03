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
