<?php

namespace Tests\Feature;

use App\Enums\PurchaseRequestStatus;
use App\Events\ListChanged;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Models\PurchaseRequest;
use App\Models\SparePart;
use App\Models\User;
use App\Services\LiveLists;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->app->usePublicPath(storage_path('framework/testing/public'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path());
        parent::tearDown();
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function requestWithFile(string $name, string $content = 'x'): MaintenanceRequest
    {
        $employee = $this->user('employee');
        $this->actingAs($employee)->post('/requests', [
            'department_id' => $employee->department_id, 'priority_id' => Priority::query()->value('id'), 'description' => 'لا يعمل',
            'files' => [UploadedFile::fake()->createWithContent($name, $content)],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        return MaintenanceRequest::latest('id')->firstOrFail();
    }

    public function test_a_file_of_a_request_opens_only_for_people_who_can_see_the_request(): void
    {
        $url = $this->requestWithFile('note.txt', '<html><script>alert(1)</script></html>')->attachments()->value('file_url');
        $around = str_replace('/uploads/', '/uploads/branding/../', $url);
        File::ensureDirectoryExists(public_path('uploads/branding'));

        $this->get($url)->assertRedirect('/login');
        $this->actingAs($this->user('kitchen'))->get($url)->assertOk();
        $this->actingAs($this->user('tech1'))->get($url)->assertForbidden();
        $this->get($around)->assertForbidden();
        $this->actingAs($this->user('employee'))->get($url)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'max-age=3600, private');
        $this->get('/uploads/../index.php')->assertNotFound();
    }

    public function test_the_phone_app_gets_links_that_open_without_signing_in(): void
    {
        $request = $this->requestWithFile('invoice.pdf');
        $url = $request->attachments()->value('file_url');
        $token = $this->postJson('/api/login', ['username' => 'admin', 'password' => '1234'])->json('token');

        $link = $this->withToken($token)->getJson("/api/requests/{$request->id}")->json('request.attachments.0.url');
        auth()->logout();
        $this->flushHeaders();

        $this->get($link)->assertOk();
        $this->get(str_replace('signature=', 'signature=0', $link))->assertRedirect('/login');
        $opened = $this->actingAs($this->user('admin'))->get($url, ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8; wv) Chrome/140'])->assertRedirectContains('signature=');
        auth()->logout();
        $this->get($opened->headers->get('Location'))->assertOk();
    }

    public function test_a_new_password_is_long_enough_and_signs_the_other_browsers_out(): void
    {
        $change = fn (string $password) => $this->put('/password', ['current_password' => '1234', 'password' => $password, 'password_confirmation' => $password]);
        $this->post('/login', ['username' => 'employee', 'password' => '1234'])->assertSessionHasNoErrors();
        $this->get('/r')->assertOk();

        $change('1234567')->assertSessionHasErrors('password');
        $change('12345678')->assertSessionHasNoErrors();
        $this->get('/r')->assertOk();

        $this->user('employee')->update(['password' => 'changed elsewhere']);
        auth()->forgetGuards();
        $this->get('/r')->assertRedirect('/login');
    }

    public function test_changed_parts_are_announced_once_and_only_to_people_who_see_them(): void
    {
        $part = SparePart::firstOrFail();
        $purchase = PurchaseRequest::create(['created_by_id' => $this->user('coord')->id, 'status' => PurchaseRequestStatus::PendingApproval]);
        $this->travel(5)->minutes();
        $this->actingAs($this->user('admin'))->get('/parts')->assertOk();
        Event::fake([ListChanged::class]);

        $this->post("/parts/{$part->id}/adjust", ['delta' => 1])->assertRedirect();
        Event::assertDispatchedTimes(ListChanged::class, 1);
        Event::assertDispatched(ListChanged::class, fn (ListChanged $event) => $event->ids === [$part->id] && $event->broadcastOn()->name === 'private-list.spare_parts');

        $changes = fn (string $user, string $list) => $this->actingAs($this->user($user))
            ->getJson('/live/changes?'.http_build_query(['since' => now()->subMinute()->toIso8601String(), 'list' => $list]))->json('listIds');
        $this->assertSame([$part->id], $changes('admin', 'spare_parts'));
        $this->assertSame([], $changes('employee', 'spare_parts'));
        $this->assertSame([], $changes('admin', 'purchase_requests'));
        $purchase->delete();
        $this->assertSame([$purchase->id], $changes('admin', 'purchase_requests'));
        $this->assertFalse(LiveLists::isOpenTo($this->user('tech1'), 'purchase_requests'));
        $this->assertFalse(LiveLists::isOpenTo($this->user('admin'), 'users'));
    }
}
