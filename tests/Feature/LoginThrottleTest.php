<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function apiLogin(string $password, string $address, string $username = 'tech1'): ?string
    {
        return $this->withHeader('X-Forwarded-For', $address)
            ->postJson('/api/login', ['username' => $username, 'password' => $password])
            ->json('errors.username.0');
    }

    public function test_eleventh_failure_from_one_address_is_blocked_on_both_logins(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['username' => 'tech1', 'password' => 'wrong'])->assertSessionHasErrors(['username' => __('InvalidLogin')]);
            $this->postJson('/api/login', ['username' => 'tech1', 'password' => 'wrong'])->assertJsonPath('errors.username.0', __('InvalidLogin'));
        }

        $this->post('/login', ['username' => 'tech1', 'password' => '1234'])->assertSessionHasErrors(['username' => __('TooManyAttempts')]);
        $this->postJson('/api/login', ['username' => 'tech1', 'password' => '1234'])->assertJsonPath('errors.username.0', __('TooManyAttempts'));
        $this->assertGuest();

        $this->travel(301)->seconds();
        $this->post('/login', ['username' => 'tech1', 'password' => '1234'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user('tech1'));
    }

    public function test_changing_the_forwarded_address_does_not_allow_more_than_thirty_guesses_an_hour(): void
    {
        foreach (range(1, 30) as $attempt) {
            $this->assertSame(__('InvalidLogin'), $this->apiLogin('wrong', "10.0.0.{$attempt}"));
        }

        $this->assertSame(__('TooManyAttempts'), $this->apiLogin('1234', '10.0.1.1'));
        $this->assertNull($this->apiLogin('1234', '10.0.1.1', 'tech2'));

        $this->travel(3601)->seconds();
        $this->assertNull($this->apiLogin('1234', '10.0.1.1'));
    }

    public function test_successful_login_clears_the_address_counter_but_not_the_account_counter(): void
    {
        foreach (range(1, 3) as $round) {
            foreach (range(1, 9) as $attempt) {
                $this->apiLogin('wrong', '10.0.0.1');
            }
            $this->assertNull($this->apiLogin('1234', '10.0.0.1'));
        }

        foreach (range(1, 3) as $attempt) {
            $this->assertSame(__('InvalidLogin'), $this->apiLogin('wrong', '10.0.0.1'));
        }
        $this->assertSame(__('TooManyAttempts'), $this->apiLogin('1234', '10.0.0.1'));
    }

    public function test_changing_the_password_signs_the_phone_out(): void
    {
        $token = $this->postJson('/api/login', ['username' => 'tech1', 'password' => '1234'])->json('token');

        $this->actingAs($this->user('tech1'))->put('/password', [
            'current_password' => '1234', 'password' => '56785678', 'password_confirmation' => '56785678',
        ])->assertSessionHasNoErrors();

        $this->withToken($token)->getJson('/api/tasks')->assertUnauthorized();
    }

    public function test_api_token_is_accepted_only_in_the_authorization_header(): void
    {
        $token = $this->postJson('/api/login', ['username' => 'tech1', 'password' => '1234'])->json('token');

        $this->getJson('/api/tasks?api_token='.$token)->assertUnauthorized();
        $this->getJson('/api/tasks?api_token[]=x')->assertUnauthorized();
    }
}
