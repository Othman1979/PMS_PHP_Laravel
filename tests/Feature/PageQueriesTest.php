<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\MaintenanceRequest;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageQueriesTest extends TestCase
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
        $this->actingAs($this->user('employee'))->post('/r/EQ-FRZ-001', ['description' => 'Not cooling'])->assertRedirect();

        return MaintenanceRequest::latest('id')->firstOrFail();
    }

    /** @return list<string> */
    private function queriesOf(string $username, string $url): array
    {
        $this->actingAs($this->user($username));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    /** @return list<string> tables read by the page */
    private function tablesReadBy(string $username, string $url): array
    {
        return collect($this->queriesOf($username, $url))->map(fn (string $query) => preg_match('/from "(\w+)"/', $query, $match) ? $match[1] : null)
            ->filter()->unique()->values()->all();
    }

    /** @return array<string, array{string, string}> */
    public static function listPages(): array
    {
        return [
            'dashboard' => ['admin', '/'],
            'request list' => ['admin', '/requests?all=1'],
            'technician tasks' => ['tech1', '/requests/mine'],
        ];
    }

    #[DataProvider('listPages')]
    public function test_more_rows_do_not_add_queries(string $username, string $url): void
    {
        Setting::set(Setting::DASHBOARD_WIDGETS, implode(',', Setting::WIDGETS));
        $assign = fn (int $from) => MaintenanceRequest::where('id', '>=', $from)->update(['status' => RequestStatus::Assigned, 'assigned_technician_id' => $this->user('tech1')->id]);
        $assign($this->newRequest()->id);
        $this->queriesOf($username, $url);
        $withOneRow = count($this->queriesOf($username, $url));

        $first = $this->newRequest()->id;
        foreach (['coord', 'kitchen', 'foodsafety'] as $creator) {
            $this->actingAs($this->user($creator))->post('/r/EQ-OVN-001', ['description' => 'Door loose'])->assertRedirect();
        }
        $assign($first);

        $this->assertSame($withOneRow, count($this->queriesOf($username, $url)));
    }

    public function test_dashboard_reads_only_the_data_of_the_chosen_sections(): void
    {
        $this->newRequest();

        $this->assertNotContains('preventive_maintenance_plans', $this->tablesReadBy('admin', '/'));

        Setting::set(Setting::DASHBOARD_WIDGETS, 'pm');
        $this->assertContains('preventive_maintenance_plans', $this->tablesReadBy('admin', '/'));
    }

    public function test_completion_lists_are_read_only_for_the_technician_who_can_complete(): void
    {
        $mr = $this->newRequest();
        $mr->update(['status' => RequestStatus::InProgress, 'assigned_technician_id' => $this->user('tech1')->id]);

        $this->assertEmpty(array_intersect(['spare_parts', 'fault_types', 'postpone_reasons'], $this->tablesReadBy('coord', "/requests/{$mr->id}")));
        $this->assertEmpty(array_diff(['spare_parts', 'fault_types', 'postpone_reasons'], $this->tablesReadBy('tech1', "/requests/{$mr->id}")));
    }
}
