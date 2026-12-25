<?php

use App\Http\Controllers\Account\NotificationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\RequestsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');

Route::middleware('auth.token')->group(function () {
    Route::get('/mobile-config', [CatalogController::class, 'configuration']);
    Route::get('/equipment', [CatalogController::class, 'equipment'])->middleware('can:report-fault');
    Route::get('/request-options', [CatalogController::class, 'options']);

    Route::controller(RequestsController::class)->group(function () {
        Route::get('/tasks', 'tasks');
        Route::get('/my-requests', 'mine');
        Route::post('/requests', 'store')->middleware('can:report-fault');
        Route::prefix('requests/{maintenanceRequest}')->middleware('can:view-request,maintenanceRequest')->group(function () {
            Route::get('/', 'show');
            Route::post('/actions/{action}', 'action')->whereIn('action', ['accept', 'accept-start', 'start', 'wait-parts', 'resume']);
            Route::post('/complete', 'complete');
            Route::post('/comments', 'comment');
            Route::post('/participate', 'participate');
        });
    });

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/broadcasting/auth', fn (Request $request) => Broadcast::auth($request));
});
