@php
    use App\Enums\Permission as P;
    use App\Enums\Role;
    $user = auth()->user();
    $brandName = \App\Support\Branding::name();
    $brandLogo = \App\Support\Branding::logoUrl();
    $canManage = $user?->canManage() ?? false;
    $showPane = $user !== null && $user->hasNavPane();
    $inDialog = request()->boolean(\App\Http\Middleware\HandleFormDialog::QUERY) || request()->boolean(\App\Http\Middleware\HandleFormDialog::INPUT);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <x-head :title="$title ?? null" />
    {{ $styles ?? '' }}
</head>
<body class="{{ $inDialog ? 'in-dialog' : ($showPane ? 'has-pane' : '') }}" data-dialog-size="{{ $dialogSize ?? 'md' }}">
    @unless ($inDialog)
    <header class="titlebar">
        @if ($showPane)
            <button type="button" class="titlebar-btn" id="paneToggle" aria-label="{{ __('Menu') }}" title="{{ __('Menu') }}">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        @endif
        <a class="titlebar-brand" href="{{ route('home') }}">
            @if ($brandLogo)
                <img class="brand-logo" src="{{ $brandLogo }}" alt="">
            @else
            <span class="brand-icon">
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
            </span>
            @endif
            <span class="titlebar-name">{{ $brandName }}</span>
        </a>
        <div class="titlebar-actions">
            @if ($user)
                <button type="button" id="pushToggle" class="btn btn-sm btn-warning d-none"
                        data-label-enable="{{ __('Push_Enable') }}" data-label-on="{{ __('Push_On') }}" data-label-test="{{ __('Push_Test') }}"
                        data-msg-enabled="{{ __('Push_Enabled') }}" data-msg-denied="{{ __('Push_Denied') }}"
                        data-msg-ios="{{ __('Push_IosHint') }}" data-msg-unsupported="{{ __('Push_Unsupported') }}" data-msg-error="{{ __('Error_Generic') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    <span class="push-label">{{ __('Push_Enable') }}</span>
                </button>
            @endif
            @if ($user)
                <x-notification-bell />
            @endif
            <x-culture-switcher />
            @if ($user)
                <div class="dropdown">
                    <button type="button" class="titlebar-btn titlebar-user" data-bs-toggle="dropdown" aria-expanded="false" title="{{ $user->full_name }}">
                        <span class="avatar">{{ $user->initial() }}</span>
                        <span class="titlebar-username">{{ $user->full_name }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <div class="px-3 py-2">
                            <div class="fw-semibold">{{ __('Hello') }}, {{ $user->full_name }}</div>
                            <div class="small text-muted">{{ $user->username }} · {{ $user->role->label() }}</div>
                        </div>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="{{ route('password.edit') }}">{{ __('ChangePassword') }}</a>
                        <form action="{{ route('logout') }}" method="post">
                            @csrf
                            <button type="submit" class="dropdown-item">{{ __('Logout') }}</button>
                        </form>
                    </div>
                </div>
            @else
                <a class="titlebar-btn" href="{{ route('login') }}">{{ __('Login') }}</a>
            @endif
        </div>
    </header>

    @if ($showPane)
        <nav class="navpane" id="navPane" aria-label="{{ __('Menu') }}">
            <x-nav-item route="home" :label="__('Dashboard')" icon="home" />
            <x-nav-item route="requests.index" :label="__('Requests')" icon="requests" active="requests.index|requests.show" />
            <x-nav-item route="requests.create" :label="__('NewRequest')" icon="add" />
            @if ($user->hasRole(Role::Employee, Role::DepartmentManager))
                <x-nav-item route="quick.find" :label="__('QuickRequest')" icon="qr" />
            @endif
            <x-nav-item route="equipment.index" :label="__('Equipment')" icon="equipment" active="equipment.*" />

            @if ($user->can(P::PmManage->value) || $user->can(P::ReportsView->value))
                <div class="navpane-header">{{ $user->can(P::PmManage->value) ? __('PreventiveMaintenance') : __('FoodSafetySection') }}</div>
                @if ($user->can(P::PmManage->value))
                    <x-nav-item route="pm.index" :label="__('PMPlans')" icon="calendar" active="pm.*" />
                    <x-nav-item route="checklists.index" :label="__('Checklists')" icon="checklist" active="checklists.*" />
                @endif
                @if ($user->can(P::ReportsView->value))
                    <x-nav-item route="reports.index" :label="__('Reports')" icon="reports" active="reports.*" />
                @endif
            @endif
            @if ($user->can(P::PartsView->value) || $user->can(P::PurchasesManage->value))
                <div class="navpane-header">{{ __('SpareParts') }}</div>
                @if ($user->can(P::PartsView->value))
                    <x-nav-item route="parts.index" :label="__('Stock')" icon="stock" active="parts.index|parts.create|parts.edit" />
                @endif
                @if ($user->can(P::PurchasesManage->value))
                    <x-nav-item route="purchases.index" :label="__('PurchaseRequests')" icon="cart" active="purchases.index|purchases.show|purchases.receive|receipts.show" />
                    <x-nav-item route="purchases.create" :label="__('NewPurchaseRequest')" icon="cartadd" />
                @endif
                @if ($user->can(P::PmManage->value))
                    <x-nav-item route="parts.movements" :label="__('StockMovements')" icon="movements" />
                @endif
            @endif
            @if ($user->can(P::UsersManage->value) || $user->can(P::SettingsManage->value))
                <div class="navpane-header">{{ __('Administration') }}</div>
                @if ($user->can(P::SettingsManage->value))
                    <x-nav-item route="branches.index" :label="__('Branches')" icon="building" active="branches.*" />
                    <x-nav-item route="departments.index" :label="__('Departments')" icon="building" active="departments.*" />
                @endif
                @if ($user->can(P::UsersManage->value))
                    <x-nav-item route="users.index" :label="__('Users')" icon="users" active="users.*" />
                    <x-nav-item route="groups.index" :label="__('UserGroups')" icon="users" active="groups.*" />
                @endif
                @if ($user->can(P::SettingsManage->value))
                    <div class="navpane-header">{{ __('SystemSettings') }}</div>
                    <x-nav-item route="priorities.index" :label="__('Priorities')" icon="flag" active="priorities.*" />
                    <x-nav-item route="fault-types.index" :label="__('FaultTypes')" icon="bolt" active="fault-types.*" />
                    <x-nav-item route="fault-causes.index" :label="__('FaultCauses')" icon="search" active="fault-causes.*" />
                    <x-nav-item route="repair-actions.index" :label="__('RepairActions')" icon="checklist" active="repair-actions.*" />
                    <x-nav-item route="postpone-reasons.index" :label="__('PostponeReasons')" icon="calendar" active="postpone-reasons.*" />
                    <x-nav-item route="settings.index" :label="__('GeneralSettings')" icon="settings" active="settings.*" />
                @endif
            @endif
            @if ($user->isDeveloper())
                <div class="navpane-header">{{ __('Developer') }}</div>
                <x-nav-item route="developer.settings.index" :label="__('DeveloperSettings')" icon="settings" active="developer.*" />
            @endif
        </nav>
        <div class="navpane-backdrop" id="paneBackdrop"></div>
    @endif
    @endunless

    @if ($inDialog)
        <main role="main" class="dialog-main">
            <x-flash />
            {{ $slot }}
        </main>
    @else
        <div class="page">
            <main role="main" class="page-main">
                <x-flash />
                {{ $slot }}
            </main>
        </div>

        <div id="toastZone" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
    @endif

    <script src="{{ asset('lib/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('js/image-resize.js') }}?v={{ filemtime(public_path('js/image-resize.js')) }}"></script>
    <script src="{{ asset('js/form-dialog.js') }}?v={{ filemtime(public_path('js/form-dialog.js')) }}" data-close-label="{{ __('Close') }}"></script>
    @unless ($inDialog)
        <script src="{{ asset('js/push.js') }}?v={{ filemtime(public_path('js/push.js')) }}"></script>
        <script src="{{ asset('js/navpane.js') }}?v={{ filemtime(public_path('js/navpane.js')) }}"></script>
    @endunless
    <x-live-scripts />
    {{ $scripts ?? '' }}
    <script src="{{ asset('js/combo-select.js') }}?v={{ filemtime(public_path('js/combo-select.js')) }}" data-empty="{{ __('NoResults') }}"></script>
</body>
</html>
