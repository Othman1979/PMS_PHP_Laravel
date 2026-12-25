<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\StartSession as Middleware;
use Illuminate\Support\Facades\Auth;

/** A page fetched before the click may never be opened, so it leaves the session as it was; only a session that starts with it is kept. */
class StartSession extends Middleware
{
    protected function saveSession($request): void
    {
        if (! $request->prefetch() || ! Auth::hasUser() || Auth::viaRemember()) {
            parent::saveSession($request);
        }
    }
}
