<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\LoginThrottle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request, LoginThrottle $throttle): RedirectResponse
    {
        $throttle->attempt($request, fn (array $credentials) => Auth::attempt($credentials, $request->boolean('remember')));
        $request->session()->regenerate();
        if ($request->user()->locale === null) {
            $request->user()->forceFill(['locale' => app()->getLocale()])->save();
        }
        ActivityLog::record('login');

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        ActivityLog::record('logout');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
