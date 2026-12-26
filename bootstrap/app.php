<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsDeveloper;
use App\Http\Middleware\HandleFormDialog;
use App\Http\Middleware\SendToOwnScreen;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StartSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddSecurityHeaders::class);
        $middleware->authenticateSessions();
        $middleware->web(append: [SetLocale::class, EnsureUserIsActive::class, HandleFormDialog::class], replace: [Illuminate\Session\Middleware\StartSession::class => StartSession::class]);
        $middleware->encryptCookies(except: [SetLocale::COOKIE]);
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'own-screen' => SendToOwnScreen::class,
            'auth.token' => AuthenticateApiToken::class,
            'developer' => EnsureUserIsDeveloper::class,
        ]);
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
