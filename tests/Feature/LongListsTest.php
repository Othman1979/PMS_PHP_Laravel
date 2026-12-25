<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Equipment;
use App\Models\PreventiveMaintenancePlan;
use App\Models\Priority;
use App\Models\SparePart;
use App\Models\User;
use App\Models\UserGroup;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LongListsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
    }

    public function test_stock_buttons_of_every_row_use_the_shared_forms(): void
    {
        $part = SparePart::query()->firstOrFail();

        $page = $this->get(route('parts.index'))->assertOk();

        $page->assertSee('form="adjustForm" formaction="'.route('parts.adjust', $part).'" name="delta" value="-1"', false);
        $page->assertSee('form="deleteForm" formaction="'.route('parts.destroy', $part).'"', false);
        $this->assertSharedForms($page->getContent(), ['adjustForm' => null, 'deleteForm' => 'DELETE']);
    }

    public function test_plan_buttons_of_every_row_use_the_shared_forms(): void
    {
        $plan = PreventiveMaintenancePlan::query()->first() ?? PreventiveMaintenancePlan::create([
            'equipment_id' => Equipment::query()->firstOrFail()->id, 'task_description_en' => 'Check', 'task_description_ar' => 'فحص',
            'strategy' => 'TimeBased', 'frequency_days' => 30, 'next_due_date' => today(), 'is_active' => true,
        ]);

        $page = $this->get(route('pm.index'))->assertOk();

        $page->assertSee('form="doneForm" formaction="'.route('pm.done', $plan).'"', false);
        $page->assertSee('form="deleteForm" formaction="'.route('pm.destroy', $plan).'"', false);
        $this->assertSharedForms($page->getContent(), ['doneForm' => null, 'deleteForm' => 'DELETE']);
    }

    public function test_a_badge_escapes_the_name_and_color_an_admin_typed(): void
    {
        $priority = new Priority(['name_en' => '<b>High</b>', 'name_ar' => '<b>High</b>', 'color' => '"><i>']);

        $badge = (string) $priority->toBadge('fs-6');

        $this->assertStringContainsString('&lt;b&gt;High&lt;/b&gt;', $badge);
        $this->assertStringNotContainsString('<i>', $badge);
        $this->assertStringNotContainsString('<b>', $badge);
    }

    public function test_the_menu_offers_only_what_the_user_may_open(): void
    {
        $group = UserGroup::create(['name_en' => 'Reports', 'name_ar' => 'تقارير']);
        $group->syncPermissions([Permission::ReportsView->value]);
        $manager = User::where('role', 'DepartmentManager')->firstOrFail();
        $manager->groups()->sync([$group->id]);

        $menu = $this->menuOf($manager->fresh());

        $this->assertStringContainsString(route('reports.index'), $menu);
        $this->assertStringContainsString(__('FoodSafetySection'), $menu);
        foreach (['pm.index', 'parts.movements', 'users.index', 'settings.index', 'developer.settings.index'] as $hidden) {
            $this->assertStringNotContainsString('"'.route($hidden).'"', $menu);
        }
        $this->assertStringNotContainsString(__('Administration'), $menu);
    }

    private function menuOf(User $user): string
    {
        $this->assertSame(1, preg_match('/<nav class="navpane".*?<\/nav>/s', $this->actingAs($user)->get(route('requests.index'))->assertOk()->getContent(), $menu));

        return $menu[0];
    }

    /** @param array<string, string|null> $forms form id => spoofed method */
    private function assertSharedForms(string $html, array $forms): void
    {
        foreach ($forms as $id => $method) {
            $this->assertSame(1, preg_match('/<form id="'.$id.'" method="post"[^>]*>(.*?)<\/form>/s', $html, $form), "$id is missing");
            $this->assertStringContainsString('name="_token"', $form[1]);
            $this->assertSame($method !== null, str_contains($form[1], 'name="_method" value="'.$method.'"'));
        }
    }
}
