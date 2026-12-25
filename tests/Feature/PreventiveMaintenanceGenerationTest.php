<?php

namespace Tests\Feature;

use App\Enums\PmStrategy;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\PreventiveMaintenancePlan;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PreventiveMaintenanceGenerationTest extends TestCase
{
    use RefreshDatabase;

    private PreventiveMaintenancePlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->plan = PreventiveMaintenancePlan::query()->firstOrFail();
        $this->plan->update(['next_due_date' => today()]);
    }

    private function generate(): void
    {
        $this->artisan('cmms:generate-pm')->assertSuccessful();
    }

    public function test_every_admin_and_coordinator_hears_about_a_generated_request(): void
    {
        User::query()->update(['locale' => 'en']);

        $this->generate();

        $request = MaintenanceRequest::query()->sole();
        $told = UserNotification::query()->where('tag', 'request-'.$request->id)
            ->where('title', 'like', '%'.__('Push_NewRequestTitle', [], 'en').'%')->pluck('user_id')->all();
        $this->assertEqualsCanonicalizing(User::activeIds(Role::Admin, Role::Coordinator), $told);
        $this->assertContains($request->created_by_id, $told);
    }

    public function test_the_admin_who_presses_generate_is_not_told_about_the_new_request(): void
    {
        User::query()->update(['locale' => 'en']);
        $admin = User::where('username', 'admin')->firstOrFail();

        $this->actingAs($admin)->post('/pm/generate')->assertRedirect();

        $request = MaintenanceRequest::query()->sole();
        $told = UserNotification::query()->where('tag', 'request-'.$request->id)
            ->where('title', 'like', '%'.__('Push_NewRequestTitle', [], 'en').'%')->pluck('user_id')->all();
        $this->assertNotContains($admin->id, $told);
        $this->assertContains(User::where('username', 'coord')->value('id'), $told);
    }

    public function test_an_unconfirmed_completion_does_not_stop_the_plan(): void
    {
        $this->generate();
        MaintenanceRequest::query()->sole()->update(['status' => RequestStatus::Completed, 'completed_at' => now()]);

        $this->travel($this->plan->frequency_days)->days();
        $this->generate();

        $this->assertSame(2, $this->plan->requests()->count());
    }

    public function test_an_unfinished_request_holds_the_plan_back(): void
    {
        $this->generate();

        $this->travel($this->plan->frequency_days)->days();
        $this->generate();

        $this->assertSame(1, $this->plan->requests()->count());
    }

    public function test_a_plan_taken_by_another_run_is_not_generated_twice(): void
    {
        $taken = false;
        DB::listen(function (QueryExecuted $query) use (&$taken) {
            if (! $taken && str_contains($query->sql, 'preventive_maintenance_plans')) {
                $taken = true;
                DB::table('preventive_maintenance_plans')->update(['next_due_date' => today()->addDays(30)]);
            }
        });

        $this->generate();

        $this->assertTrue($taken);
        $this->assertSame(0, MaintenanceRequest::query()->count());
    }

    public function test_equipment_shows_the_earliest_date_of_all_its_plans(): void
    {
        $sooner = $this->plan->equipment->pmPlans()->create([
            'strategy' => PmStrategy::TimeBased, 'frequency_days' => 7, 'next_due_date' => today()->addDays(3),
            'task_description_en' => 'Weekly clean', 'task_description_ar' => 'تنظيف أسبوعي',
        ]);

        $this->generate();
        $this->assertNextMaintenance($sooner->next_due_date->toDateString());

        $sooner->delete();
        $this->assertNextMaintenance(today()->addDays($this->plan->frequency_days)->toDateString());
    }

    private function assertNextMaintenance(string $date): void
    {
        $this->assertSame($date, Equipment::findOrFail($this->plan->equipment_id)->next_maintenance_date->toDateString());
    }
}
