<?php

namespace App\Models\Concerns;

use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

trait RequestAccess
{
    /** The list version of isVisibleTo(): keep both in step. */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        match (true) {
            $user->canWatchAllRequests() => null,
            $user->role === Role::DepartmentManager => $query->where(fn (Builder $own) => $own
                ->where('department_id', $user->department_id)->orWhere('created_by_id', $user->id)),
            $user->role === Role::Technician => $query->assignedTo($user->id),
            default => $query->where('created_by_id', $user->id),
        };
    }

    public function isVisibleTo(User $user): bool
    {
        return match (true) {
            $user->canWatchAllRequests() => true,
            $user->role === Role::DepartmentManager => $this->department_id === $user->department_id || $this->created_by_id === $user->id,
            $user->role === Role::Technician => $this->hasTechnician($user),
            default => $this->created_by_id === $user->id,
        };
    }

    public function isLeadTechnician(User $user): bool
    {
        return $user->canBeAssigned() && $this->assigned_technician_id === $user->id;
    }

    public function hasTechnician(User $user): bool
    {
        return $user->canBeAssigned() && in_array($user->id, $this->technicianIds(), true);
    }

    public function isRequesterSide(User $user): bool
    {
        return $this->created_by_id === $user->id || $this->isDepartmentManager($user) || $user->isAdmin();
    }

    public function canRelease(User $user): bool
    {
        return $user->canApproveFoodSafety() || $this->isDepartmentManager($user);
    }

    public function canCancel(User $user): bool
    {
        if ($user->isTechnician() || in_array($this->status, [RequestStatus::Closed, RequestStatus::Cancelled], true)) {
            return false;
        }

        return $user->hasPermission(Permission::RequestsCancel)
            || ($user->hasPermission(Permission::RequestsCancelOwn)
                && $this->created_by_id === $user->id
                && in_array($this->status, [RequestStatus::New, RequestStatus::UnderReview, RequestStatus::Assigned], true));
    }

    public function canReopen(User $user): bool
    {
        return ! $user->isTechnician()
            && in_array($this->status, [RequestStatus::Closed, RequestStatus::Cancelled], true)
            && $user->hasPermission(Permission::RequestsReopen);
    }

    private function isDepartmentManager(User $user): bool
    {
        return $user->role === Role::DepartmentManager && $this->department_id === $user->department_id;
    }
}
