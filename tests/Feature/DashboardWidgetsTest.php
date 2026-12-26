<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\Setting;
use App\Models\User;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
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

    public function test_dashboard_has_no_charts_by_default(): void
    {
        $this->actingAs($this->user('admin'))->get('/')
            ->assertOk()
            ->assertSee('id="stat-open"', false)
            ->assertSee('id="todayCards"', false)
            ->assertDontSee('id="recentRows"', false)
            ->assertDontSee('id="criticalCard" class', false)
            ->assertDontSee('data-status-count="', false)
            ->assertDontSee(__('FoodSafetySection'))
            ->assertDontSee('<canvas', false)
            ->assertDontSee('chart.umd.js', false);
    }

    public function test_admin_chooses_dashboard_sections_from_settings(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->put(route('settings.update'), [
            'archive_days' => 1,
            'backup_keep' => 14,
            'dashboard_widgets' => ['critical', 'chart_status'],
        ])->assertRedirect(route('settings.index'));

        $this->assertSame(['critical', 'chart_status'], Setting::dashboardWidgets());
        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertSee('id="chartStatus"', false)
            ->assertDontSee('id="stat-open"', false)
            ->assertDontSee('id="recentRows"', false)
            ->assertDontSee('id="chartTrend"', false);
    }

    public function test_unknown_dashboard_section_is_rejected(): void
    {
        $this->actingAs($this->user('admin'))->put(route('settings.update'), [
            'archive_days' => 1,
            'backup_keep' => 14,
            'dashboard_widgets' => ['bogus'],
        ])->assertSessionHasErrors('dashboard_widgets.0');
    }

    public function test_request_cards_show_every_not_completed_request_from_any_date(): void
    {
        $employee = $this->user('employee');
        $create = fn (string $text) => app(RequestWorkflow::class)->create($employee, null, $employee->department_id, $text, Priority::default(), location: 'Kitchen');
        $open = $create('Fryer not heating');
        $create('Old leak')->forceFill(['created_at' => now()->subDays(5)])->save();
        $create('Door handle loose')->update(['status' => RequestStatus::Closed]);
        $create('Mixer fixed')->update(['status' => RequestStatus::Completed]);
        $create('Wrong report')->update(['status' => RequestStatus::Cancelled]);

        $this->actingAs($this->user('admin'))->get('/')
            ->assertOk()
            ->assertSee(__('OpenRequestCards'))
            ->assertSee($open->request_number)
            ->assertSee('Fryer not heating')
            ->assertSee('Old leak')
            ->assertSee(now()->subDays(5)->format('Y-m-d'))
            ->assertSee($open->priority->color, false)
            ->assertDontSee('Door handle loose')
            ->assertDontSee('Mixer fixed')
            ->assertDontSee('Wrong report');
    }

    public function test_technician_workload_table_counts_open_requests_per_technician(): void
    {
        $employee = $this->user('employee');
        $tech = $this->user('tech1');
        $mr = app(RequestWorkflow::class)->create($employee, null, $employee->department_id, 'Sink leaking', Priority::default(), location: 'Kitchen');
        $mr->update(['status' => RequestStatus::InProgress, 'assigned_technician_id' => $tech->id]);

        $this->actingAs($this->user('admin'))->get('/')
            ->assertOk()
            ->assertSee(__('TechnicianWorkload'))
            ->assertSee($tech->full_name);
    }

    public function test_live_changes_returns_only_visible_requests_changed_since(): void
    {
        $employee = $this->user('employee');
        $since = now()->subSecond();
        $mr = app(RequestWorkflow::class)->create($employee, null, $employee->department_id, 'Sink leaking', Priority::default(), location: 'Kitchen');

        $this->actingAs($employee)->getJson(route('live.changes', ['since' => $since->toIso8601String()]))
            ->assertOk()->assertJsonPath('ids', [$mr->id]);
        $this->actingAs($employee)->getJson(route('live.changes', ['since' => now()->addMinute()->toIso8601String()]))
            ->assertOk()->assertJsonPath('ids', []);

        $other = MaintenanceRequest::query()->whereKeyNot($mr->id)->where('department_id', '!=', $employee->department_id)->value('id');
        $tech = $this->user('tech1');
        $ids = $this->actingAs($tech)->getJson(route('live.changes', ['since' => $since->toIso8601String()]))->json('ids');
        $this->assertNotContains($mr->id, $ids);
        $this->assertTrue($other === null || ! in_array($other, $ids, true));
    }

    public function test_request_list_and_page_poll_for_changes(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('requests.index'))->assertOk()->assertSee('data-live-self="*"', false)->assertSee('live\/changes', false);
    }
}
