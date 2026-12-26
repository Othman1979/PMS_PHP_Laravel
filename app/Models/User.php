<?php

namespace App\Models;

use App\Enums\EquipmentCategory;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\TechnicianTrade;
use App\Models\Concerns\RemembersRelated;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;

#[Fillable(['username', 'full_name', 'email', 'phone', 'password', 'role', 'department_id', 'specialty', 'trade', 'locale', 'is_active', 'is_developer'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, RemembersRelated;

    /** For new passwords; the ones people already have keep working. */
    public const PASSWORD_MIN = 8;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'specialty' => EquipmentCategory::class,
            'trade' => TechnicianTrade::class,
            'is_active' => 'boolean',
            'is_developer' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // A new password also signs the phone app out.
        static::updating(function (self $user) {
            if ($user->isDirty('password')) {
                $user->api_token = null;
            }
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function specialtyLabel(): string
    {
        return implode(' · ', array_filter([$this->trade?->label(), $this->specialty?->label()]));
    }

    public function assignedRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'assigned_technician_id');
    }

    public function scopeVisibleTo(Builder $query, ?User $viewer): Builder
    {
        return $viewer?->isDeveloper() ? $query : $query->where('is_developer', false);
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** @return list<string> roles that can be assigned maintenance requests (the admin also works as a technician) */
    public static function assignableRoles(): array
    {
        return [Role::Technician->value, Role::Admin->value];
    }

    public function canBeAssigned(): bool
    {
        return in_array($this->role?->value, self::assignableRoles(), true) && ! $this->is_developer;
    }

    public function scopeAssignable(Builder $query): Builder
    {
        return $query->whereIn('role', self::assignableRoles())->where('is_active', true)->where('is_developer', false);
    }

    /** @return list<int> */
    public static function activeIds(Role ...$roles): array
    {
        return static::query()->whereIn('role', $roles)->where('is_active', true)->pluck('id')->all();
    }

    public function isDeveloper(): bool
    {
        return (bool) $this->is_developer;
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(UserGroup::class)->withTimestamps();
    }

    /** @var Collection<int, string>|null */
    private ?Collection $resolvedPermissions = null;

    private ?int $resolvedPermissionsVersion = null;

    /** @return Collection<int, string> granted by any of the user's groups */
    public function permissions(): Collection
    {
        if ($this->resolvedPermissions === null || $this->resolvedPermissionsVersion !== UserGroup::$version) {
            $this->resolvedPermissions = UserGroupPermission::query()
                ->whereIn('user_group_id', $this->groups()->select('user_groups.id'))
                ->distinct()
                ->pluck('permission');
            $this->resolvedPermissionsVersion = UserGroup::$version;
        }

        return $this->resolvedPermissions;
    }

    public function hasPermission(Permission|string $permission): bool
    {
        $value = $permission instanceof Permission ? $permission->value : $permission;

        return $this->isAdmin() || $this->permissions()->contains($value);
    }

    /** Admins are changed by admins only, and holders of the settings permission only by other holders. */
    public function canManageUser(self $user): bool
    {
        return $this->isAdmin() || (! $user->isAdmin()
            && ($this->hasPermission(Permission::SettingsManage) || ! $user->hasPermission(Permission::SettingsManage)));
    }

    public function forgetPermissions(): void
    {
        $this->resolvedPermissions = null;
    }

    public function attachDefaultGroup(): void
    {
        $group = UserGroup::defaultFor($this->role);
        if ($group !== null) {
            $this->groups()->syncWithoutDetaching([$group->id]);
        }
        $this->forgetPermissions();
    }

    public function canManage(): bool
    {
        return $this->hasPermission(Permission::RequestsAssign);
    }

    public function canWatchAllRequests(): bool
    {
        return $this->hasPermission(Permission::RequestsViewAll);
    }

    public function canApproveFoodSafety(): bool
    {
        return $this->hasPermission(Permission::RequestsFoodSafety);
    }

    public function isFoodSafety(): bool
    {
        return $this->role === Role::FoodSafety;
    }

    public function isTechnician(): bool
    {
        return $this->role === Role::Technician;
    }

    public function isEmployee(): bool
    {
        return $this->role === Role::Employee;
    }

    public function hasNavPane(): bool
    {
        return ! $this->isEmployee() && ! $this->isTechnician();
    }

    public function preferredLocale(): string
    {
        return $this->locale ?: config('app.default_locale');
    }

    public function initial(): string
    {
        return mb_strtoupper(mb_substr($this->full_name ?: $this->username, 0, 1));
    }
}
