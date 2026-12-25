<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\MaintenanceRequest;
use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Gate::before(fn (User $user) => $user->isAdmin() ? true : null);
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
        Gate::define('view-request', fn (User $user, MaintenanceRequest $request) => $request->isVisibleTo($user));
        Gate::define('report-fault', fn (User $user) => ! $user->isTechnician());
    }
}
