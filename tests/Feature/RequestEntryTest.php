<?php

namespace Tests\Feature;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\User;
use App\Services\Equipment\QrCodeService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RequestEntryTest extends TestCase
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

    public function test_phone_can_send_the_default_priority_it_was_given_even_when_hidden_from_quick_entry(): void
    {
        $this->user('employee')->forceFill(['api_token' => hash('sha256', 'employee')])->save();
        $hidden = Priority::query()->where('is_default', false)->firstOrFail();
        $hidden->update(['show_in_quick' => false]);
        Priority::default()->update(['show_in_quick' => false]);
        $equipment = Equipment::where('code', 'EQ-POS-001')->firstOrFail();
        $given = $this->withToken('employee')->getJson('/api/request-options')->json('defaultPriorityId');

        $this->postJson('/api/requests', ['equipment_id' => $equipment->id, 'description' => 'Broken', 'priority_id' => $given])->assertCreated();
        $this->postJson('/api/requests', ['equipment_id' => $equipment->id, 'description' => 'Broken', 'priority_id' => $hidden->id])
            ->assertUnprocessable()->assertJsonValidationErrors('priority_id');
    }

    public function test_equipment_code_with_a_slash_opens_from_its_label(): void
    {
        $equipment = Equipment::create(['code' => 'A/C-01', 'name' => 'Air conditioner', 'category' => EquipmentCategory::Refrigeration,
            'department_id' => $this->user('employee')->department_id, 'status' => EquipmentStatus::Working]);
        $url = app(QrCodeService::class)->quickRequestUrl($equipment->code);

        $this->actingAs($this->user('employee'))->get($url)->assertOk()->assertSee('Air conditioner');
        $this->post($url, ['description' => 'Not cooling'])->assertRedirect();

        $this->assertSame($equipment->id, MaintenanceRequest::latest('id')->value('equipment_id'));
        $this->get('/r/general')->assertOk()->assertViewIs('quick.general');
    }

    public function test_long_attachment_names_are_cut_to_the_column_size(): void
    {
        $this->actingAs($this->user('coord'))->post('/requests', [
            'department_id' => $this->user('coord')->department_id, 'description' => 'Leak', 'priority_id' => Priority::default()->id,
            'files' => [UploadedFile::fake()->create(str_repeat('ص', 240).'.pdf', 5, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $attachment = MaintenanceRequest::latest('id')->firstOrFail()->attachments()->firstOrFail();
        File::delete(public_path(ltrim($attachment->file_url, '/')));
        File::deleteDirectory(public_path('uploads/requests/'.$attachment->request_id));
        $this->assertSame(200, mb_strlen($attachment->file_name));
    }

    public function test_zip_attachments_are_refused_with_an_error(): void
    {
        $before = MaintenanceRequest::count();

        $this->actingAs($this->user('coord'))->post('/requests', [
            'department_id' => $this->user('coord')->department_id, 'description' => 'Leak', 'priority_id' => Priority::default()->id,
            'files' => [UploadedFile::fake()->create('photos.zip', 5)],
        ])->assertSessionHasErrors('files.0');

        $this->assertSame($before, MaintenanceRequest::count());
    }

    public function test_malformed_list_filters_are_ignored_and_not_remembered(): void
    {
        $this->actingAs($this->user('coord'))->get('/requests?status[]=New&q[]=x')->assertOk();

        $this->get('/requests')->assertOk();
        $this->actingAs($this->user('employee'))->get('/r?q[]=x')->assertOk();
    }
}
