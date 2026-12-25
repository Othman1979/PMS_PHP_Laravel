<?php

namespace Tests\Feature;

use App\Enums\CalibrationResult;
use App\Enums\EquipmentCategory;
use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserGroup;
use App\Models\UserGroupPermission;
use App\Reports\EquipmentCostReport;
use App\Reports\ReportFilters;
use App\Services\Equipment\QrCodeService;
use App\Services\FileUploadService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class BackofficeFixesTest extends TestCase
{
    use RefreshDatabase;

    private string $publicPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->publicPath = storage_path('framework/testing/backoffice-public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicPath);
        parent::tearDown();
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function userForm(User $user, array $changes = []): array
    {
        return [...$user->only(['full_name', 'username', 'department_id']), 'role' => $user->role->value, 'is_active' => '1',
            'groups' => $user->groups()->pluck('user_groups.id')->all(), ...$changes];
    }

    public function test_saving_your_own_account_keeps_your_role(): void
    {
        $coord = $this->user('coord');
        $group = UserGroup::create(['name_ar' => 'مستخدمون', 'name_en' => 'Accounts']);
        $group->syncPermissions([Permission::UsersManage->value]);
        $coord->groups()->attach($group);

        $this->actingAs($coord)->put(route('users.update', $coord), $this->userForm($coord, ['full_name' => 'New name', 'role' => 'Admin']))
            ->assertSessionHasNoErrors();

        $this->assertSame('New name', $coord->fresh()->full_name);
        $this->assertSame(Role::Coordinator, $coord->fresh()->role);
    }

    public function test_only_a_new_password_signs_the_phone_out(): void
    {
        $tech = $this->user('tech1');
        $tech->forceFill(['api_token' => 'token'])->save();
        $this->actingAs($this->user('admin'));

        $this->put(route('users.update', $tech), $this->userForm($tech, ['full_name' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame('token', $tech->fresh()->api_token);

        $this->put(route('users.update', $tech), $this->userForm($tech, ['password' => 'changed']))->assertSessionHasNoErrors();
        $this->assertNull($tech->fresh()->api_token);
    }

    public function test_choosing_another_default_priority_replaces_the_old_one(): void
    {
        $urgent = Priority::where('code', 'Urgent')->firstOrFail();

        $this->actingAs($this->user('admin'))->put(route('priorities.update', $urgent), [
            ...$urgent->only(['name_en', 'name_ar', 'color', 'rank']), 'is_default' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame([$urgent->id], Priority::where('is_default', true)->pluck('id')->all());
    }

    public function test_edit_forms_offer_the_current_department_even_when_it_is_inactive(): void
    {
        $equipment = Equipment::where('code', 'EQ-POS-001')->firstOrFail();
        $user = User::factory()->create(['department_id' => $equipment->department_id]);
        Department::whereKey($equipment->department_id)->update(['is_active' => false]);
        $this->actingAs($this->user('admin'));

        foreach ([route('equipment.edit', $equipment), route('users.edit', $user)] as $page) {
            $this->assertContains($equipment->department_id, $this->get($page)->assertOk()->viewData('departments')->modelKeys());
        }
    }

    public function test_recording_an_older_calibration_keeps_the_newer_dates(): void
    {
        $freezer = Equipment::where('code', 'EQ-FRZ-001')->firstOrFail();
        $calibrate = fn (int $daysAgo) => $this->actingAs($this->user('admin'))->post(route('equipment.calibrate', $freezer), [
            'calibrated_at' => today()->subDays($daysAgo)->toDateString(), 'result' => CalibrationResult::Pass->value, 'provider' => "Lab {$daysAgo}",
        ])->assertSessionHasNoErrors();

        $calibrate(700);
        $this->assertSame(1, $freezer->calibrations()->count());
        $this->assertEquals($freezer->only(['last_calibration_date', 'next_calibration_date', 'calibration_provider']),
            $freezer->fresh()->only(['last_calibration_date', 'next_calibration_date', 'calibration_provider']));

        $calibrate(0);
        $this->assertTrue($freezer->fresh()->last_calibration_date->isToday());
        $this->assertSame('Lab 0', $freezer->fresh()->calibration_provider);
    }

    public static function malformedLists(): array
    {
        return array_map(fn (string $url) => [$url], [
            '/equipment?q[]=x', '/equipment?category[]=x', '/equipment?status[]=x', '/purchases?status[]=x',
            '/parts/movements?type[]=x', '/reports/stock?movement_type[]=x',
        ]);
    }

    #[DataProvider('malformedLists')]
    public function test_a_malformed_filter_is_ignored(string $url): void
    {
        $this->actingAs($this->user('admin'))->get($url)->assertOk();
    }

    public function test_deleting_a_built_in_group_explains_why_it_is_refused(): void
    {
        $this->actingAs($this->user('admin'))->delete(route('groups.destroy', UserGroup::defaultFor(Role::Coordinator)))
            ->assertSessionHas('err', __('Error_DefaultGroupLocked'));
    }

    public function test_activity_filters_offer_every_logged_action_and_hide_developers(): void
    {
        User::factory()->create(['full_name' => 'Hidden Developer', 'role' => Role::Admin, 'is_developer' => true]);

        $page = $this->actingAs($this->user('admin'))->get(route('settings.activity'))->assertOk();

        $this->assertNotContains('Hidden Developer', $page->viewData('users')->pluck('full_name'));
        preg_match_all("/ActivityLog::record\('(\w+)'/", implode('', array_map(fn ($file) => $file->getContents(), File::allFiles(app_path()))), $logged);
        $this->assertSame([], array_diff($logged[1], ActivityLog::ACTIONS));
    }

    public function test_clearing_all_data_keeps_the_company_logo(): void
    {
        foreach (['branding/logo.png', 'equipment/photo.jpg'] as $file) {
            File::ensureDirectoryExists(dirname($this->publicPath.'/uploads/'.$file));
            File::put($this->publicPath.'/uploads/'.$file, 'x');
        }
        Setting::set(Setting::COMPANY_LOGO, '/uploads/branding/logo.png');
        $this->app->usePublicPath($this->publicPath);

        $this->artisan('cmms:reset-data', ['--force' => true])->assertSuccessful();

        $this->assertFileExists($this->publicPath.'/uploads/branding/logo.png');
        $this->assertDirectoryDoesNotExist($this->publicPath.'/uploads/equipment');
    }

    public function test_long_file_names_fit_the_attachment_column(): void
    {
        $this->app->usePublicPath($this->publicPath);

        $saved = app(FileUploadService::class)->save(UploadedFile::fake()->create(str_repeat('ص', 230).'.jpg', 1), 'requests');

        $this->assertSame(200, mb_strlen($saved['name']));
        $this->assertStringEndsWith('ص.jpg', $saved['name']);
    }

    public function test_the_app_still_receives_a_branch_key_for_every_department(): void
    {
        $this->user('admin')->forceFill(['api_token' => hash('sha256', 'app')])->save();
        $departments = $this->withToken('app')->getJson('/api/request-options')->assertOk()->json('departments');

        $this->assertNotEmpty($departments);
        foreach ($departments as $department) {
            $this->assertSame(['id', 'en', 'ar', 'branch'], array_keys($department));
        }
    }

    public function test_label_links_keep_slashes_and_encode_everything_else_as_before(): void
    {
        config(['cmms.public_url' => 'https://cmms.example']);
        $url = app(QrCodeService::class)->quickRequestUrl(...);

        $this->assertSame('https://cmms.example/r/A/C-01', $url('A/C-01'));
        foreach (['EQ-0001', 'فرن 1', 'A&B?c#d%2', 'x+y'] as $code) {
            $this->assertSame('https://cmms.example/r/'.rawurlencode($code), $url($code));
        }
    }

    public function test_filtering_the_cost_report_to_one_machine_does_not_change_its_verdict(): void
    {
        [$cheap, $costly] = Equipment::whereIn('code', ['EQ-FRZ-001', 'EQ-OVN-001'])->orderBy('code')->get()->all();
        foreach ([[$cheap, 10], [$costly, 990]] as [$equipment, $cost]) {
            MaintenanceRequest::create([
                'equipment_id' => $equipment->id, 'department_id' => $equipment->department_id, 'created_by_id' => $this->user('employee')->id,
                'description' => 'x', 'priority_id' => Priority::value('id'), 'status' => RequestStatus::Completed, 'cost_labor' => $cost,
            ]);
        }

        $report = new EquipmentCostReport;
        $rows = $report->rows(ReportFilters::fromRequest(new Request(['equipment_id' => $cheap->id]), $report->filterKeys(), null));

        $this->assertCount(1, $rows);
        $this->assertSame(1.0, $rows[0]['department_share']);
        $this->assertSame(EquipmentCostReport::VERDICT_OK, $rows[0]['verdict_code']);
    }

    public function test_a_photo_that_cannot_be_stored_is_refused(): void
    {
        $this->app->usePublicPath($this->publicPath);

        $this->actingAs($this->user('admin'))->post(route('equipment.store'), [
            'name' => 'Ice Machine', 'category' => EquipmentCategory::Refrigeration->value, 'department_id' => Department::value('id'),
            'status' => 'Working', 'photo' => UploadedFile::fake()->create('photo.bmp', 10, 'image/bmp'),
        ])->assertSessionHasErrors('photo');

        $this->assertDatabaseMissing('equipment', ['name' => 'Ice Machine']);
    }

    public function test_a_failed_save_keeps_the_permissions_the_group_had(): void
    {
        $group = UserGroup::defaultFor(Role::Coordinator);
        $before = $group->permissionValues();
        UserGroupPermission::creating(fn () => throw new RuntimeException('connection lost'));

        try {
            $group->syncPermissions([Permission::ReportsView->value]);
        } catch (RuntimeException) {
        }

        $this->assertNotSame([], $before);
        $this->assertEqualsCanonicalizing($before, $group->fresh()->permissionValues());
    }
}
