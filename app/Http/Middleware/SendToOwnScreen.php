<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SendToOwnScreen
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user->hasRole(...array_map(Role::from(...), $roles))) {
            return $next($request);
        }
        $request->session()->reflash();

        return redirect()->route($user->isTechnician() ? 'requests.mine' : 'quick.find');
    }
}
