<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageScriptsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    public function test_login_page_loads_only_the_service_worker_script(): void
    {
        $this->assertSame(['js/push.js'], $this->scriptsOn('/login'));
    }

    public function test_realtime_libraries_are_loaded_only_when_reverb_is_configured(): void
    {
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
        config(['broadcasting.default' => 'log']);
        $this->assertNotContains('lib/echo/echo.iife.js', $this->scriptsOn('/requests'));

        config(['broadcasting.default' => 'reverb', 'reverb.apps.apps.0.key' => 'test-key']);
        $this->assertContains('lib/echo/echo.iife.js', $this->scriptsOn('/requests'));
        $this->assertContains('lib/pusher/pusher.min.js', $this->scriptsOn('/requests'));
    }

    public function test_a_form_dialog_does_not_open_a_second_live_connection(): void
    {
        config(['broadcasting.default' => 'reverb', 'reverb.apps.apps.0.key' => 'test-key']);

        $scripts = $this->actingAs(User::where('username', 'admin')->firstOrFail())->scriptsOn('/departments/create?dialog=1');

        $this->assertSame([], array_values(array_intersect(['js/live.js', 'lib/echo/echo.iife.js', 'lib/pusher/pusher.min.js'], $scripts)));
        $this->assertContains('js/form-dialog.js', $scripts);
        $this->get('/departments/create?dialog=1')->assertDontSee('name="cmms-live"', false);
    }

    public function test_pages_and_dialogs_with_forms_load_the_double_send_guard(): void
    {
        $this->actingAs(User::where('username', 'admin')->firstOrFail());

        foreach (['/requests/create', '/departments/create?dialog=1', '/r/general'] as $page) {
            $this->assertContains('js/submit-once.js', $this->scriptsOn($page), $page);
        }
    }

    public function test_qr_decoder_is_fetched_by_the_scanner_and_not_with_the_page(): void
    {
        $this->actingAs(User::where('username', 'employee')->firstOrFail());

        $this->assertNotContains('lib/jsqr/jsQR.js', $this->scriptsOn('/r'));
        $this->get('/r')->assertSee('jsQR.js?v=', false);
    }

    public function test_every_local_script_and_stylesheet_address_carries_a_version(): void
    {
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
        config(['broadcasting.default' => 'reverb', 'reverb.apps.apps.0.key' => 'test-key']);

        foreach (['/login', '/', '/requests', '/equipment', '/reports', '/purchases/create', '/r'] as $page) {
            preg_match_all('/(?:src|href)="([^"]+\.(?:js|css)[^"]*)"/', (string) $this->get($page)->getContent(), $found);
            foreach ($found[1] as $address) {
                $this->assertMatchesRegularExpression('/\?v=[1-9]\d*$/', $address, "{$address} on {$page}");
            }
        }
    }

    public function test_service_worker_has_one_listener_for_each_lifecycle_event(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));

        $this->assertSame(1, substr_count($worker, "addEventListener('install'"));
        $this->assertSame(1, substr_count($worker, "addEventListener('activate'"));
    }

    /** @return list<string> script files the page loads, without host and version */
    private function scriptsOn(string $url): array
    {
        preg_match_all('/<script[^>]* src="([^"]+)"/', (string) $this->get($url)->assertOk()->getContent(), $found);

        return array_map(fn (string $src) => ltrim((string) parse_url($src, PHP_URL_PATH), '/'), $found[1]);
    }
}
