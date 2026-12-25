<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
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

    public function test_a_page_fetched_before_the_click_leaves_the_session_alone(): void
    {
        config(['session.driver' => 'database']);

        $this->get('/requests?status=Closed', ['Sec-Purpose' => 'prefetch'])->assertOk();
        $this->assertDatabaseCount('sessions', 0);

        $this->get('/requests?status=Closed')->assertOk();
        $this->assertDatabaseCount('sessions', 1);
    }
}
