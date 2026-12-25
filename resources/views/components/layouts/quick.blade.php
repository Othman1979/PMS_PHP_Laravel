<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <x-head :title="$title ?? null" />
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/quick.css') }}">
</head>
<body class="quick-body">
    <header class="quick-bar">
        <a class="quick-brand" href="{{ route('quick.find') }}">
            <span class="brand-icon"><x-brand-icon size="17" /></span>
            {{ __('QuickRequest') }}
        </a>
        <div class="d-flex align-items-center gap-1">
            <x-culture-switcher />
            <a class="quick-home" href="{{ auth()->user()->isEmployee() ? route('quick.mine') : route('requests.index') }}" title="{{ __('MyRequests') }}">
                <x-icon size="20"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></x-icon>
                <span class="quick-home-label">{{ __('MyRequests') }}</span>
            </a>
            <form action="{{ route('logout') }}" method="post" class="d-flex">
                @csrf
                <button type="submit" class="quick-home" title="{{ __('Logout') }}" aria-label="{{ __('Logout') }}">
                    <x-icon size="20"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></x-icon>
                </button>
            </form>
        </div>
    </header>
    <main class="quick-main">
        <x-flash />
        {{ $slot }}
    </main>
    <div id="toastZone" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
    <x-script src="lib/bootstrap/dist/js/bootstrap.bundle.min.js" />
    <x-script src="js/image-resize.js" />
    <x-script src="js/submit-once.js" />
    <x-live-scripts />
    {{ $scripts ?? '' }}
    <x-script src="js/combo-select.js" data-empty="{{ __('NoResults') }}" />
</body>
</html>
