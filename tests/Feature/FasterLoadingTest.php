<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\Priority;
use App\Models\SparePart;
use App\Models\User;
use App\Support\AssetBundle;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FasterLoadingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    public function test_the_joined_files_match_the_code(): void
    {
        foreach (AssetBundle::build() as $name => $contents) {
            $this->assertStringEqualsFile(public_path('build/'.$name), $contents, "{$name} is out of date: run php artisan cmms:assets");
        }
    }

    public function test_small_lists_are_read_once_and_again_after_a_change(): void
    {
        $equipment = Equipment::firstOrFail();
        Department::remembered();
        Branch::remembered();

        DB::enableQueryLog();
        $name = $equipment->department->localized_name;
        $this->assertSame([], DB::getQueryLog());

        $equipment->department->update(['name_ar' => 'قسم جديد', 'name_en' => 'New name']);
        $this->assertNotSame($name, $equipment->fresh()->department->localized_name);
    }

    public function test_an_inactive_row_is_offered_only_where_it_is_already_chosen(): void
    {
        $priority = Priority::choices()->last();
        $priority->update(['is_active' => false]);

        $this->assertFalse(Priority::choices()->contains($priority));
        $this->assertTrue(Priority::choices($priority->id)->contains($priority));
    }

    public function test_long_lists_arrive_in_parts_that_together_hold_every_row(): void
    {
        SparePart::query()->delete();
        foreach (range(1, 120) as $number) {
            SparePart::create(['name' => 'Part '.intdiv($number, 3), 'part_number' => "PN-{$number}", 'quantity' => 1, 'minimum_quantity' => 0, 'unit_cost' => 1]);
        }

        $found = [];
        for ($address = '/parts', $parts = 0; $address !== null; $parts++) {
            $page = $this->get($address)->assertOk();
            preg_match_all('/<td>(PN-\d+)<\/td>/', $page->getContent(), $numbers);
            $found = [...$found, ...$numbers[1]];
            $address = $page->viewData('parts')->nextPageUrl();
        }

        $this->assertSame(3, $parts);
        $this->assertCount(120, $found);
        $this->assertCount(120, array_unique($found));
        $this->get('/parts?q=PN-117')->assertSee('PN-117')->assertDontSee('PN-116');
    }

    public function test_a_page_fetched_before_the_click_leaves_the_session_alone(): void
    {
        config(['session.driver' => 'database']);

        $this->get('/requests?status=Closed', ['Sec-Purpose' => 'prefetch'])->assertOk();
        $this->assertDatabaseCount('sessions', 0);

        $this->get('/requests?status=Closed')->assertOk();
        $this->assertDatabaseCount('sessions', 1);
    }
}
