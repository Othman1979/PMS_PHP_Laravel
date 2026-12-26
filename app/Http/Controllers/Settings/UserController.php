<?php

namespace App\Http\Controllers\Settings;

use App\Enums\EquipmentCategory;
use App\Enums\Role;
use App\Enums\TechnicianTrade;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        return view('users.index', [
            'users' => User::with(['department', 'groups'])->visibleTo($request->user())->orderBy('role')->orderBy('full_name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request->user(), new User(['role' => Role::Employee, 'is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $groups = Arr::pull($data, 'groups', []) ?? [];
        $user = User::create($data);
        $groups === [] ? $user->attachDefaultGroup() : $user->groups()->sync($groups);
        ActivityLog::record('user_created', $user, $user->username.' ('.$user->role->value.') '.__('Groups').': '.$this->groupNames($user));

        return redirect()->route('users.index')->with('ok', 'Saved');
    }

    public function edit(Request $request, User $user): View
    {
        $this->ensureManageable($request, $user);

        return $this->form($request->user(), $user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureManageable($request, $user);
        $data = $this->validated($request, $user);
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }
        $groups = Arr::pull($data, 'groups', []) ?? [];
        $defaultGroup = fn (): array => array_filter([UserGroup::defaultFor($user->role)?->id]);
        $oldDefault = $defaultGroup();
        $user->update($data);
        if ($user->wasChanged('role')) {
            $groups = [...array_diff($groups, $oldDefault), ...$defaultGroup()];
        }
        if ($groups === []) {
            $groups = $user->is($request->user()) ? $user->groups()->pluck('user_groups.id')->all() : $defaultGroup();
        }
        $changes = $user->groups()->sync(array_unique($groups));
        $user->forgetPermissions();
        $groupsChanged = $changes['attached'] !== [] || $changes['detached'] !== [];
        ActivityLog::record('user_updated', $user, $user->username.' ('.$user->role->value.')'.($groupsChanged ? ' '.__('Groups').': '.$this->groupNames($user) : ''));

        return redirect()->route('users.index')->with('ok', 'Saved');
    }

    private function ensureManageable(Request $request, User $user): void
    {
        abort_if($user->isDeveloper() && ! $request->user()->isDeveloper(), 404);
        abort_unless($request->user()->canManageUser($user), 403);
    }

    /** @return Collection<int, UserGroup> */
    private function grantableGroups(User $manager): Collection
    {
        return UserGroup::query()->with('permissions')->orderBy('id')->get()->filter(fn (UserGroup $group) => $group->isGrantableBy($manager));
    }

    /** @return list<Role> all roles for an admin; others cannot give the admin role or one whose default group is out of their reach */
    private function grantableRoles(User $manager): array
    {
        return array_values(array_filter(Role::cases(), fn (Role $role) => $manager->isAdmin()
            || ($role !== Role::Admin && UserGroup::defaultFor($role)?->isGrantableBy($manager) !== false)));
    }

    private function groupNames(User $user): string
    {
        return $user->groups()->get()->map(fn (UserGroup $g) => $g->name_en)->implode(', ') ?: '-';
    }

    private function form(User $manager, User $user): View
    {
        return view('users.form', [
            'user' => $user,
            'departments' => Department::choices($user->department_id),
            'roles' => $this->grantableRoles($manager),
            'groups' => $this->grantableGroups($manager),
            'selectedGroups' => old('groups', $user->exists ? $user->groups()->pluck('user_groups.id')->all() : []),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user): array
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:100', 'alpha_dash', Rule::unique('users', 'username')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'role' => ['required', $user?->is($request->user()) ? Rule::enum(Role::class) : Rule::enum(Role::class)->only([...$this->grantableRoles($request->user()), $user?->role])],
            'specialty' => ['nullable', Rule::enum(EquipmentCategory::class)],
            'trade' => ['nullable', Rule::enum(TechnicianTrade::class)],
            'password' => [$user === null ? 'required' : 'nullable', 'string', 'min:'.User::PASSWORD_MIN],
            'is_active' => ['boolean'],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['integer', Rule::in($this->grantableGroups($request->user())->pluck('id'))],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        if ($user?->is($request->user())) {
            $data['role'] = $user->role->value;
            $data['is_active'] = true;
        }
        if ($data['role'] !== Role::Technician->value) {
            $data['specialty'] = null;
            $data['trade'] = null;
        }

        return $data;
    }
}
