<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LiveUpdatesTest extends TestCase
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

    private function newRequest(string $code = 'EQ-POS-001'): MaintenanceRequest
    {
        $this->actingAs($this->user('employee'))->post("/r/{$code}", ['description' => 'Screen is black'])->assertRedirect();

        return MaintenanceRequest::latest('id')->firstOrFail();
    }

    public function test_a_change_in_the_same_second_as_a_poll_is_reported_by_the_next_poll(): void
    {
        $this->travelTo('2026-12-01 10:00:00.2');
        $mr = $this->newRequest();
        $this->travelTo('2026-12-01 11:00:00.2');
        $live = $this->actingAs($this->user('admin'))->getJson('/live/changes?since='.urlencode(now()->subMinute()->toIso8601String()));
        $stats = $this->getJson('/dashboard/stats?since='.urlencode(now()->subMinute()->toIso8601String()));

        $this->travelTo('2026-12-01 11:00:00.8');
        $mr->fresh()->touch();
        $this->travelTo('2026-12-01 11:00:15.2');

        $this->assertSame([], $live->json('ids'));
        $this->assertSame([], $stats->json('changes'));
        $this->getJson('/live/changes?since='.urlencode($live->json('now')))->assertJsonPath('ids', [$mr->id]);
        $next = $this->getJson('/dashboard/stats?since='.urlencode($stats->json('now')))->assertJsonPath('changes.0.id', $mr->id);
        $this->travelTo('2026-12-01 11:00:30.2');
        $this->getJson('/dashboard/stats?since='.urlencode($next->json('now')))->assertJsonPath('changes', []);
    }

    public function test_dashboard_poll_returns_the_newest_twenty_changes_oldest_first(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $mr = $this->newRequest();
        foreach (range(1, 24) as $minute) {
            $copy = $mr->replicate()->fill(['request_number' => "MR-COPY-{$minute}"]);
            $copy->timestamps = false;
            $copy->forceFill(['created_at' => now(), 'updated_at' => now()->addMinutes($minute)])->save();
        }
        $this->travelTo('2026-12-01 11:00:00');

        $numbers = $this->actingAs($this->user('admin'))->getJson('/dashboard/stats?since='.urlencode(now()->subHours(2)->toIso8601String()))->json('changes.*.requestNumber');

        $this->assertSame(array_map(fn (int $minute) => "MR-COPY-{$minute}", range(5, 24)), $numbers);
    }

    public function test_polls_reject_a_malformed_date_with_422(): void
    {
        $this->actingAs($this->user('admin'));

        $this->getJson('/live/changes?since=abc')->assertUnprocessable();
        $this->getJson('/dashboard/stats?since=abc')->assertUnprocessable();
    }

    public function test_assigning_broadcasts_after_the_response_and_once_per_message(): void
    {
        $sent = collect();
        Broadcast::extend('recording', fn () => new class($sent) extends NullBroadcaster
        {
            public function __construct(private $sent) {}

            public function broadcast(array $channels, $event, array $payload = []): void
            {
                $this->sent->push(['event' => $event, 'channels' => array_map(strval(...), $channels), 'title' => $payload['title'] ?? null]);
            }
        });
        $mr = $this->newRequest('EQ-FRZ-001');
        User::query()->update(['locale' => 'en']);
        config(['broadcasting.connections.recording' => ['driver' => 'recording'], 'broadcasting.default' => 'recording']);
        $beforeResponse = null;
        Event::listen(RequestHandled::class, function () use (&$beforeResponse, $sent) {
            $beforeResponse ??= $sent->count();
        });
        $known = UserNotification::max('id');

        $this->actingAs($this->user('coord'))->post("/requests/{$mr->id}/assign", ['technician_id' => $this->user('tech1')->id])->assertRedirect();

        $this->assertSame(0, $beforeResponse);
        $this->assertSame(['request.changed', 'notification', 'notification', 'notification'], $sent->pluck('event')->all());
        $staff = $sent->firstWhere('title', __('Push_AssignedStaffTitle', [], 'en').' '.$mr->request_number);
        $this->assertEqualsCanonicalizing(
            ['private-user.'.$this->user('admin')->id, 'private-user.'.$this->user('foodsafety')->id], $staff['channels']);
        $this->assertEqualsCanonicalizing(
            [$this->user('tech1')->id, $this->user('admin')->id, $this->user('foodsafety')->id, $this->user('employee')->id, $this->user('kitchen')->id],
            UserNotification::where('id', '>', $known)->pluck('user_id')->all());
    }

    public function test_live_changes_do_not_add_rows_or_counts_to_the_archive(): void
    {
        $this->actingAs($this->user('admin'));

        $this->get(route('requests.index', ['all' => 1]))->assertOk()->assertSee('"canInsert":true');
        $this->get(route('requests.index', ['archived' => 1]))->assertOk()->assertSee('"canInsert":false')->assertSee('"countDepartments":[]');
    }

    public function test_the_page_itself_carries_the_unread_count(): void
    {
        $this->newRequest();
        $coordinator = $this->user('coord');
        $unread = UserNotification::where('user_id', $coordinator->id)->unread()->count();
        $this->assertGreaterThan(0, $unread);

        $this->actingAs($coordinator)->get(route('requests.index', ['all' => 1]))
            ->assertSee('<span class="notif-count badge rounded-pill bg-danger">'.$unread.'</span>', false);

        $this->postJson(route('notifications.read-all'))->assertOk();
        $this->get(route('requests.index', ['all' => 1]))
            ->assertSee('<span class="notif-count badge rounded-pill bg-danger d-none">0</span>', false);
    }
}
