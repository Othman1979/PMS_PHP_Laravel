<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\StartSession as Middleware;
use Illuminate\Support\Facades\Auth;

/** A page fetched before the click may never be opened, and a picture is not a page, so they leave the session as it was; only a session that starts with them is kept. */
class StartSession extends Middleware
{
    protected function saveSession($request): void
    {
        if (! ($request->prefetch() || $request->routeIs('uploads.show')) || ! Auth::hasUser() || Auth::viaRemember()) {
            parent::saveSession($request);
        }
    }
}
