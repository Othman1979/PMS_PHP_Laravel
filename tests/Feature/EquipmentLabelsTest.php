<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentLabelsTest extends TestCase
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

    public function test_equipment_list_offers_selection_and_bulk_label_printing_to_managers(): void
    {
        $first = Equipment::orderBy('code')->firstOrFail();

        $this->actingAs($this->user('admin'))->get('/equipment')
            ->assertOk()
            ->assertSee('data-select-all', false)
            ->assertSee('name="ids[]" value="'.$first->id.'"', false)
            ->assertSee(route('equipment.labels'), false)
            ->assertSee(route('equipment.import.template'), false);

        $this->actingAs($this->user('kitchen'))->get('/equipment')
            ->assertOk()
            ->assertDontSee('data-select-all', false)
            ->assertDontSee('name="ids[]"', false);

        $this->actingAs($this->user('tech1'))->get('/equipment')->assertForbidden();
    }

    public function test_labels_page_prints_only_selected_equipment(): void
    {
        [$a, $b, $c] = Equipment::orderBy('code')->take(3)->get()->all();

        $response = $this->actingAs($this->user('admin'))
            ->get(route('equipment.labels', ['ids' => [$a->id, $c->id]]))
            ->assertOk()
            ->assertSee($a->code)
            ->assertSee($c->code)
            ->assertSee('id="layout"', false)
            ->assertSee('100x50', false)
            ->assertSee('src="data:image/svg+xml;base64,', false)
            ->assertDontSee(route('equipment.qr', $a), false)
            ->assertSee('href="'.route('equipment.index').'"', false)
            ->assertDontSee('history.back', false);

        if ($b->code !== $a->code && $b->code !== $c->code) {
            $response->assertDontSee('>'.$b->code.'<', false);
        }
    }

    public function test_labels_page_without_selection_prints_the_filtered_list(): void
    {
        $count = Equipment::count();

        $html = $this->actingAs($this->user('admin'))->get(route('equipment.labels'))->assertOk()->getContent();
        $this->assertSame($count, substr_count($html, 'class="pick form-check-input"'));

        $this->actingAs($this->user('employee'))->get(route('equipment.labels'))->assertForbidden();
    }

    public function test_labels_page_groups_by_department_and_preselects_only_unprinted_labels(): void
    {
        [$printed, $fresh] = Equipment::orderBy('code')->take(2)->get()->all();
        $printed->forceFill(['label_printed_at' => now()])->save();

        $this->actingAs($this->user('admin'))->get(route('equipment.labels'))
            ->assertOk()
            ->assertSee('data-dept="'.$fresh->department_id.'"', false)
            ->assertSee('class="pick form-check-input" value="'.$fresh->id.'" aria-label="'.$fresh->code.'" checked', false)
            ->assertSee('class="pick form-check-input" value="'.$printed->id.'" aria-label="'.$printed->code.'" >', false);

        $this->actingAs($this->user('admin'))->get(route('equipment.labels', ['ids' => [$printed->id]]))
            ->assertOk()
            ->assertSee('class="pick form-check-input" value="'.$printed->id.'" aria-label="'.$printed->code.'" checked', false);
    }

    public function test_confirmed_labels_are_marked_printed_and_a_code_change_clears_the_mark(): void
    {
        [$a, $b] = Equipment::orderBy('code')->take(2)->get()->all();

        $this->actingAs($this->user('employee'))->postJson(route('equipment.labels.printed'), ['labels' => [['id' => $a->id, 'code' => $a->code]]])->assertForbidden();
        $this->assertNull($a->fresh()->label_printed_at);

        $this->actingAs($this->user('admin'))->postJson(route('equipment.labels.printed'), ['labels' => [['id' => $a->id, 'code' => $a->code], ['id' => $b->id, 'code' => 'STALE-CODE']]])
            ->assertOk()->assertJson(['printed' => 1]);
        $this->assertNotNull($a->fresh()->label_printed_at);
        $this->assertNull($b->fresh()->label_printed_at);

        $a->refresh();
        $form = ['name' => $a->name, 'category' => $a->category->value, 'department_id' => $a->department_id, 'status' => $a->status->value];
        $this->actingAs($this->user('admin'))->put(route('equipment.update', $a), [...$form, 'code' => $a->code, 'name' => 'Renamed'])->assertRedirect();
        $this->assertNotNull($a->fresh()->label_printed_at);

        $this->actingAs($this->user('admin'))->put(route('equipment.update', $a), [...$form, 'code' => 'EQ-RENAMED'])->assertRedirect();
        $this->assertNull($a->fresh()->label_printed_at);
    }
}
