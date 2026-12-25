<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Events\RequestChanged;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\User;
use App\Reports\ReportFilters;
use App\Reports\RequestsReport;
use App\Reports\TechniciansReport;
use App\Services\RequestWorkflow;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharedRequestsTest extends TestCase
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

    private function token(string $username): void
    {
        $this->user($username)->forceFill(['api_token' => hash('sha256', $username)])->save();
        $this->withToken($username);
    }

    private function sharedRequest(): MaintenanceRequest
    {
        $employee = $this->user('employee');
        $mr = app(RequestWorkflow::class)->create($employee, null, $employee->department_id,
            'Ceiling light failure', Priority::default(), location: 'Above washbasin');
        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/assign", [
            'technician_id' => $this->user('tech1')->id,
            'technician_ids' => [$this->user('tech2')->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $mr->fresh();
    }

    public function test_participant_can_confirm_and_comment_but_cannot_change_shared_status(): void
    {
        $mr = $this->sharedRequest();
        $this->token('tech2');
        $this->getJson('/api/tasks')->assertJsonPath('tasks.0.id', $mr->id);
        $this->postJson("/api/requests/{$mr->id}/participate")->assertOk()->assertJsonPath('request.status', 'Assigned');
        $before = $mr->timeline()->count();
        $this->postJson("/api/requests/{$mr->id}/participate")->assertOk();
        $this->assertSame($before, $mr->timeline()->count());
        $this->postJson("/api/requests/{$mr->id}/comments", ['note' => 'Wiring checked'])->assertOk()
            ->assertJsonPath('request.timeline.0.by', $this->user('tech2')->full_name);
        foreach (['accept', 'accept-start', 'start', 'wait-parts', 'resume'] as $action) {
            $this->postJson("/api/requests/{$mr->id}/actions/{$action}")->assertForbidden();
        }
        $this->postJson("/api/requests/{$mr->id}/complete", [])->assertForbidden();
        $this->assertSame(RequestStatus::Assigned, $mr->fresh()->status);
        $this->assertSame($this->user('tech1')->id, $mr->assigned_technician_id);
    }

    public function test_removed_lead_loses_api_visibility_actions_and_future_broadcasts_until_readded(): void
    {
        $mr = $this->sharedRequest();
        app(RequestWorkflow::class)->updateTeam($mr, $this->user('coord'), [], $this->user('tech2')->id);
        $this->token('tech1');
        $this->getJson("/api/requests/{$mr->id}")->assertForbidden();
        $items = $this->getJson('/api/tasks')->assertOk()->json('tasks');
        $this->assertNotContains($mr->id, array_column($items, 'id'));
        $this->postJson("/api/requests/{$mr->id}/comments", ['note' => 'Denied'])->assertForbidden();
        $this->postJson("/api/requests/{$mr->id}/participate")->assertForbidden();
        $this->postJson("/api/requests/{$mr->id}/actions/accept-start")->assertForbidden();
        $event = new RequestChanged($mr->fresh());
        $channels = collect($event->broadcastOn())->pluck('name');
        $this->assertFalse($channels->contains('private-technician.'.$this->user('tech1')->id));
        $this->assertFalse($channels->contains('private-request.'.$mr->id));
        $this->assertSame([$this->user('tech2')->id], array_column($event->payload['team'], 'id'));

        app(RequestWorkflow::class)->updateTeam($mr->fresh(), $this->user('coord'), [$this->user('tech1')->id]);
        $this->getJson("/api/requests/{$mr->id}")->assertOk()->assertJsonCount(2, 'request.team');
        $this->assertSame(2, $mr->teamMembers()->count());
        $this->postJson("/api/requests/{$mr->id}/comments", ['note' => 'Rejoined'])->assertOk();
        $this->postJson("/api/requests/{$mr->id}/actions/accept-start")->assertForbidden();
    }

    public function test_reassignment_after_reopening_preserves_historical_work_and_counts_cost_once(): void
    {
        $mr = $this->sharedRequest();
        $mr->update(['status' => RequestStatus::InProgress]);
        $workflow = app(RequestWorkflow::class);
        $lead = $this->user('tech1');
        $next = $this->user('tech2');
        $workflow->complete($mr, $lead, 'First repair', null, 12, [], [], workedTechnicianIds: [$lead->id, $next->id]);
        $this->actingAs($this->user('admin'))->post("/requests/{$mr->id}/close")->assertRedirect();
        $this->post("/requests/{$mr->id}/reopen", ['note' => 'Fault returned'])->assertRedirect();
        $this->post("/requests/{$mr->id}/assign", ['technician_id' => $next->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($mr->fresh()->hasTechnician($lead));
        $this->actingAs($next)->post("/requests/{$mr->id}/accept-start")->assertRedirect();
        $workflow->complete($mr->fresh(), $next, 'Second repair', null, 8, [], [], workedTechnicianIds: [$next->id]);
        $this->assertEqualsCanonicalizing([$lead->id, $next->id], $mr->fresh()->actualTechnicianIds());
        $this->assertSame(20.0, $mr->fresh()->totalCost());
        $filters = ReportFilters::fromRequest(request(), [], null);
        $rows = (new TechniciansReport)->rows($filters);
        $this->assertSame(20.0, $rows->sum('cost'));
        $former = $rows->firstWhere('technician', $lead->full_name);
        $this->assertSame(1, $former['completed']);
        $this->assertSame(1, $former['lead']);
        $this->assertSame(0, $former['open']);
        $this->assertSame(0.0, $former['cost']);
        $filters = ReportFilters::fromRequest(request()->merge(['technician_id' => $lead->id]), ['technician_id'], null);
        $report = (new RequestsReport)->rows($filters);
        $this->assertCount(1, $report);
        $this->assertStringContainsString($lead->full_name, $report[0]['workers']);
        $this->assertStringContainsString($next->full_name, $report[0]['workers']);
    }

    public function test_reports_count_one_request_and_credit_only_actual_contributors(): void
    {
        $mr = $this->sharedRequest();
        $mr->update(['status' => RequestStatus::Completed, 'completed_at' => now(), 'cost_labor' => 25]);
        $mr->teamMembers()->where('user_id', $this->user('tech2')->id)->update(['worked_at' => now()]);
        $filters = ReportFilters::fromRequest(request()->merge(['technician_id' => $this->user('tech2')->id]), ['technician_id'], null);
        $requestsReport = new RequestsReport;
        $rows = $requestsReport->rows($filters);
        $this->assertCount(1, $rows);
        $this->assertSame(25.0, $requestsReport->totals($rows)['cost']);
        $this->assertStringContainsString($this->user('tech2')->full_name, $rows[0]['workers']);
        $this->assertStringNotContainsString($this->user('tech1')->full_name, $rows[0]['workers']);
        $technicians = (new TechniciansReport)->rows($filters);
        $this->assertCount(1, $technicians);
        $this->assertSame(1, $technicians[0]['participant']);
        $this->assertSame(0, $technicians[0]['lead']);
        $this->assertSame(0.0, $technicians[0]['cost']);
        $this->get('/reports/technicians/export/xlsx')->assertOk();
        $this->get('/reports/requests/export/pdf')->assertOk();
    }
}
