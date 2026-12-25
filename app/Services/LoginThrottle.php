<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginThrottle
{
    /** @param  Closure(array{username: string, password: string, is_active: true}): bool  $signIn */
    public function attempt(Request $request, Closure $signIn): void
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
        ]);

        // The database matches names more loosely than PHP (case, accents), so the account is counted by its id.
        $account = 'login:'.(User::where('username', $credentials['username'])->value('id') ?? Str::lower($credentials['username']));
        $address = $account.'|'.$request->ip();

        // The address can be forged through X-Forwarded-For, so guesses are also limited per account from anywhere.
        if (RateLimiter::tooManyAttempts($address, 10) || RateLimiter::tooManyAttempts($account, 30)) {
            throw ValidationException::withMessages(['username' => __('TooManyAttempts')]);
        }

        if (! $signIn([...$credentials, 'is_active' => true])) {
            RateLimiter::hit($address, 300);
            RateLimiter::hit($account, 3600);
            ActivityLog::record('login_failed', null, $credentials['username']);
            throw ValidationException::withMessages(['username' => __('InvalidLogin')]);
        }

        RateLimiter::clear($address);
    }
}
