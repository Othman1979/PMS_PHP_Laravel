<?php

use App\Http\Controllers\Account\AuthController;
use App\Http\Controllers\Account\LanguageController;
use App\Http\Controllers\Account\NotificationController;
use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\PushController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Equipment\ChecklistController;
use App\Http\Controllers\Equipment\EquipmentController;
use App\Http\Controllers\Equipment\EquipmentImportController;
use App\Http\Controllers\Equipment\PreventiveMaintenanceController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Requests\QuickRequestController;
use App\Http\Controllers\Requests\RequestController;
use App\Http\Controllers\Requests\RequestDecisionController;
use App\Http\Controllers\Requests\RequestListController;
use App\Http\Controllers\Requests\TechnicianWorkController;
use App\Http\Controllers\Settings\BranchController;
use App\Http\Controllers\Settings\DepartmentController;
use App\Http\Controllers\Settings\DeveloperSettingController;
use App\Http\Controllers\Settings\LookupController;
use App\Http\Controllers\Settings\PriorityController;
use App\Http\Controllers\Settings\SettingController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\UserGroupController;
use App\Http\Controllers\Stock\PurchaseRequestController;
use App\Http\Controllers\Stock\SparePartController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::post('/language', LanguageController::class)->name('language');

Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');

Route::get('/uploads/{path}', UploadController::class)->name('uploads.show')->where('path', '.+');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:20,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('/', [DashboardController::class, 'index'])->name('home')->middleware('own-screen:Technician,Employee');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/live/changes', [DashboardController::class, 'changes'])->name('live.changes');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('dashboard.stats')->middleware('can:dashboard.stats');

    Route::controller(PushController::class)->prefix('push')->name('push.')->group(function () {
        Route::get('/public-key', 'publicKey')->name('public-key');
        Route::post('/subscribe', 'subscribe')->name('subscribe');
        Route::post('/test', 'test')->name('test');
    });

    Route::controller(QuickRequestController::class)->prefix('r')->name('quick.')->group(function () {
        Route::middleware('can:report-fault')->group(function () {
            Route::get('/general', 'general')->name('general');
            Route::post('/general', 'storeGeneral')->name('general.store');
            Route::post('/{code}', 'store')->name('store')->where('code', '.*');
        });
        Route::middleware('own-screen:Technician')->group(function () {
            Route::get('/', 'find')->name('find');
            Route::get('/mine', 'mine')->name('mine');
            Route::get('/done/{maintenanceRequest}', 'done')->name('done')->middleware('can:view-request,maintenanceRequest');
            Route::get('/{code}', 'show')->name('show')->where('code', '.*');
        });
    });

    Route::prefix('requests')->name('requests.')->group(function () {
        Route::get('/', [RequestListController::class, 'index'])->name('index')->middleware('own-screen:Technician,Employee');
        Route::get('/mine', [RequestListController::class, 'mine'])->name('mine')->middleware('role:Technician');
        Route::post('/bulk', [RequestListController::class, 'bulk'])->name('bulk')->middleware('can:requests.assign');
        Route::get('/create', [RequestController::class, 'create'])->name('create')->middleware('own-screen:Technician,Employee');
        Route::post('/', [RequestController::class, 'store'])->name('store')->middleware('can:report-fault');

        Route::prefix('{maintenanceRequest}')->middleware('can:view-request,maintenanceRequest')->group(function () {
            Route::controller(RequestController::class)->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('/edit', 'edit')->name('edit')->middleware('role:Admin');
                Route::put('/', 'update')->name('update')->middleware('role:Admin');
                Route::delete('/', 'destroy')->name('destroy')->middleware('role:Admin');
            });

            Route::controller(TechnicianWorkController::class)->group(function () {
                Route::post('/participate', 'participate')->name('participate');
                foreach (['accept', 'start', 'accept-start', 'wait-parts', 'resume'] as $step) {
                    Route::post('/'.$step, 'step')->name($step)->defaults('step', $step);
                }
                Route::post('/note', 'note')->name('note');
                Route::post('/complete', 'complete')->name('complete');
            });

            Route::controller(RequestDecisionController::class)->group(function () {
                Route::post('/comment', 'comment')->name('comment');
                Route::post('/review', 'review')->name('review')->middleware('can:requests.review');
                Route::post('/assign', 'assign')->name('assign')->middleware('can:requests.assign');
                Route::post('/team', 'team')->name('team')->middleware('can:requests.assign');
                Route::post('/labor-cost', 'laborCost')->name('labor-cost')->middleware('role:Admin');
                Route::post('/confirm', 'confirm')->name('confirm');
                Route::post('/close', 'close')->name('close')->middleware('can:requests.close');
                Route::post('/release', 'release')->name('release')->middleware('can:requests.release');
                Route::post('/food-safety', 'foodSafety')->name('food-safety')->middleware('can:requests.food_safety');
                Route::post('/reopen', 'reopen')->name('reopen');
                Route::post('/cancel', 'cancel')->name('cancel');
            });
        });
    });

    Route::controller(EquipmentController::class)->prefix('equipment')->name('equipment.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('can:equipment.view');
        Route::get('/export/{format}', 'export')->name('export')->whereIn('format', ['xlsx', 'pdf'])->middleware('can:equipment.view');
        Route::get('/labels', 'labels')->name('labels')->middleware('can:equipment.manage');
        Route::post('/labels/printed', 'markLabelsPrinted')->name('labels.printed')->middleware('can:equipment.manage');
        Route::post('/{equipment}/calibrations', 'calibrate')->name('calibrate')->middleware('can:equipment.calibrate');
        Route::post('/{equipment}/commission', 'commission')->name('commission')->middleware('can:equipment.commission');
        Route::controller(EquipmentImportController::class)->prefix('import')->name('import.')->middleware('can:equipment.manage')->group(function () {
            Route::get('/template', 'template')->name('template');
            Route::get('/create', 'create')->name('create');
            Route::post('/preview', 'preview')->name('preview');
            Route::post('/', 'store')->name('store');
        });
        Route::middleware('can:equipment.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{equipment}/edit', 'edit')->name('edit');
            Route::put('/{equipment}', 'update')->name('update');
        });
        Route::delete('/{equipment}', 'destroy')->name('destroy')->middleware('can:equipment.delete');
        Route::get('/{equipment}/qr.svg', 'qr')->name('qr')->middleware('can:equipment.view');
        Route::get('/{equipment}', 'show')->name('show')->middleware('can:equipment.view');
    });

    Route::middleware('can:reports.view')->group(function () {
        Route::get('/reports', [ReportController::class, 'show'])->name('reports.index');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show')->where('report', '[a-z-]+');
        Route::get('/reports/{report}/export/{format}', [ReportController::class, 'export'])->name('reports.export')->where('report', '[a-z-]+')->whereIn('format', ['xlsx', 'pdf']);
    });

    Route::middleware('can:pm.manage')->group(function () {
        Route::controller(PreventiveMaintenanceController::class)->prefix('pm')->name('pm.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/generate', 'generate')->name('generate');
            Route::get('/{plan}/edit', 'edit')->name('edit');
            Route::put('/{plan}', 'update')->name('update');
            Route::delete('/{plan}', 'destroy')->name('destroy');
            Route::post('/{plan}/done', 'markDone')->name('done');
        });

        Route::controller(ChecklistController::class)->prefix('checklists')->name('checklists.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{checklist}/edit', 'edit')->name('edit');
            Route::put('/{checklist}', 'update')->name('update');
            Route::delete('/{checklist}', 'destroy')->name('destroy');
            Route::post('/{checklist}/items', 'addItem')->name('items.store');
            Route::delete('/{checklist}/items/{item}', 'deleteItem')->name('items.destroy')->scopeBindings();
        });

        Route::controller(PurchaseRequestController::class)->group(function () {
            Route::prefix('purchases')->name('purchases.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{purchase}', 'show')->name('show');
                Route::post('/{purchase}/approve', 'approve')->name('approve')->middleware('can:purchases.approve');
                Route::post('/{purchase}/reject', 'reject')->name('reject')->middleware('can:purchases.approve');
                Route::post('/{purchase}/cancel', 'cancel')->name('cancel');
                Route::get('/{purchase}/receive', 'receiveForm')->name('receive');
                Route::post('/{purchase}/receive', 'receive')->name('receive.store');
            });
            Route::get('/receipts/{receipt}', 'receipt')->name('receipts.show');
        });

        Route::get('/parts/movements', [SparePartController::class, 'movements'])->name('parts.movements');
    });

    Route::controller(SparePartController::class)->prefix('parts')->name('parts.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('can:parts.view');
        Route::middleware('can:parts.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{part}/edit', 'edit')->name('edit');
            Route::put('/{part}', 'update')->name('update');
            Route::post('/{part}/adjust', 'adjust')->name('adjust');
        });
        Route::delete('/{part}', 'destroy')->name('destroy')->middleware('can:parts.delete');
    });

    Route::middleware('can:users.manage')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('groups', UserGroupController::class)->except('show');
    });

    Route::middleware('can:settings.manage')->group(function () {
        Route::resource('branches', BranchController::class)->except('show');
        Route::resource('departments', DepartmentController::class)->except('show');
        Route::resource('priorities', PriorityController::class)->except('show');
        Route::resource('fault-types', LookupController::class)->except('show');
        Route::resource('fault-causes', LookupController::class)->except('show');
        Route::resource('repair-actions', LookupController::class)->except('show');
        Route::resource('postpone-reasons', LookupController::class)->except('show');
        Route::controller(SettingController::class)->prefix('settings')->name('settings.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->name('update');
            Route::post('/backup', 'backup')->name('backup');
            Route::post('/reset-data', 'resetData')->name('reset-data')->middleware('throttle:5,1');
            Route::get('/activity', 'activity')->name('activity');
        });
    });

    Route::controller(DeveloperSettingController::class)->prefix('dev/settings')->name('developer.settings.')->middleware('developer')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
    });
});
