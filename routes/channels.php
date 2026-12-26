<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\LiveLists;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('staff', fn (User $user) => $user->canWatchAllRequests());

Broadcast::channel('department.{id}', fn (User $user, int $id) => $user->canWatchAllRequests()
    || ($user->role === Role::DepartmentManager && $user->department_id === $id));

Broadcast::channel('technician.{id}', fn (User $user, int $id) => $user->id === $id || $user->canManage());

Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->id === $id);

Broadcast::channel('list.{list}', fn (User $user, string $list) => LiveLists::isOpenTo($user, $list));
