<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $user = filled($token) ? User::where('api_token', hash('sha256', $token))->where('is_active', true)->first() : null;
        abort_if($user === null, 401);

        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        app()->setLocale($request->getPreferredLanguage(['ar', 'en']) ?? config('app.locale'));

        return $next($request);
    }
}
