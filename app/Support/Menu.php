<?php

namespace App\Support;

use App\Enums\Permission as P;
use App\Enums\Role;
use App\Models\User;

/**
 * @phpstan-type Link array{url: string, label: string, icon: string, active: bool}
 */
class Menu
{
    /** @return array<string, list<Link>> links under their heading; the first group has none */
    public static function for(User $user): array
    {
        $pm = $user->can(P::PmManage);
        $reports = $user->can(P::ReportsView);
        $parts = $user->can(P::PartsView);
        $purchases = $user->can(P::PurchasesManage);
        $users = $user->can(P::UsersManage);
        $settings = $user->can(P::SettingsManage);

        return array_filter(array_map(fn (array $links) => array_values(array_filter($links)), [
            '' => [
                self::link('home', 'Dashboard', 'home'),
                self::link('requests.index', 'Requests', 'requests', 'requests.index', 'requests.show'),
                self::link('requests.create', 'NewRequest', 'add'),
                $user->hasRole(Role::DepartmentManager) ? self::link('quick.find', 'QuickRequest', 'qr') : null,
                $user->can(P::EquipmentView) ? self::link('equipment.index', 'Equipment', 'equipment', 'equipment.*') : null,
            ],
            __($pm ? 'PreventiveMaintenance' : 'FoodSafetySection') => [
                $pm ? self::link('pm.index', 'PMPlans', 'calendar', 'pm.*') : null,
                $pm ? self::link('checklists.index', 'Checklists', 'checklist', 'checklists.*') : null,
                $reports ? self::link('reports.index', 'Reports', 'reports', 'reports.*') : null,
            ],
            __('SpareParts') => [
                $parts ? self::link('parts.index', 'Stock', 'stock', 'parts.index', 'parts.create', 'parts.edit') : null,
                $purchases ? self::link('purchases.index', 'PurchaseRequests', 'cart', 'purchases.index', 'purchases.show', 'purchases.receive', 'receipts.show') : null,
                $purchases ? self::link('purchases.create', 'NewPurchaseRequest', 'cartadd') : null,
                $pm && ($parts || $purchases) ? self::link('parts.movements', 'StockMovements', 'movements') : null,
            ],
            __('Administration') => [
                $settings ? self::link('branches.index', 'Branches', 'building', 'branches.*') : null,
                $settings ? self::link('departments.index', 'Departments', 'building', 'departments.*') : null,
                $users ? self::link('users.index', 'Users', 'users', 'users.*') : null,
                $users ? self::link('groups.index', 'UserGroups', 'users', 'groups.*') : null,
            ],
            __('SystemSettings') => $settings ? [
                self::link('priorities.index', 'Priorities', 'flag', 'priorities.*'),
                self::link('fault-types.index', 'FaultTypes', 'bolt', 'fault-types.*'),
                self::link('fault-causes.index', 'FaultCauses', 'search', 'fault-causes.*'),
                self::link('repair-actions.index', 'RepairActions', 'checklist', 'repair-actions.*'),
                self::link('postpone-reasons.index', 'PostponeReasons', 'calendar', 'postpone-reasons.*'),
                self::link('settings.index', 'GeneralSettings', 'settings', 'settings.*'),
            ] : [],
            __('Developer') => [
                $user->isDeveloper() ? self::link('developer.settings.index', 'DeveloperSettings', 'settings', 'developer.*') : null,
            ],
        ]));
    }

    /** @return Link */
    private static function link(string $route, string $label, string $icon, string ...$active): array
    {
        return ['url' => route($route), 'label' => __($label), 'icon' => $icon, 'active' => request()->routeIs($active ?: $route)];
    }
}
