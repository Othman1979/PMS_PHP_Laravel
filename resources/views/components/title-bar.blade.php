@props(['user', 'showPane'])
<header class="titlebar">
    @if ($showPane)
        <button type="button" class="titlebar-btn" id="paneToggle" aria-label="{{ __('Menu') }}" title="{{ __('Menu') }}">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
    @endif
    <a class="titlebar-brand" href="{{ route('home') }}">
        @if ($logo = \App\Support\Branding::logoUrl())
            <img class="brand-logo" src="{{ $logo }}" alt="">
        @else
            <span class="brand-icon"><x-brand-icon /></span>
        @endif
        <span class="titlebar-name">{{ \App\Support\Branding::name() }}</span>
    </a>
    <div class="titlebar-actions">
        @if ($user)
            <button type="button" id="pushToggle" class="btn btn-sm btn-warning d-none"
                    data-label-enable="{{ __('Push_Enable') }}" data-label-on="{{ __('Push_On') }}" data-label-test="{{ __('Push_Test') }}"
                    data-msg-enabled="{{ __('Push_Enabled') }}" data-msg-denied="{{ __('Push_Denied') }}"
                    data-msg-ios="{{ __('Push_IosHint') }}" data-msg-unsupported="{{ __('Push_Unsupported') }}" data-msg-error="{{ __('Error_Generic') }}">
                <x-bell-icon size="15" />
                <span class="push-label">{{ __('Push_Enable') }}</span>
            </button>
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
