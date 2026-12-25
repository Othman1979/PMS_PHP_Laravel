@php
    use App\Http\Middleware\HandleFormDialog;
    $user = auth()->user();
    $inDialog = request()->boolean(HandleFormDialog::QUERY) || request()->boolean(HandleFormDialog::INPUT);
    $showPane = ! $inDialog && $user?->hasNavPane();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <x-head :title="$title ?? null" />
    {{ $styles ?? '' }}
</head>
<body @class(['in-dialog' => $inDialog, 'has-pane' => $showPane]) data-dialog-size="{{ $dialogSize ?? 'md' }}">
    @if ($inDialog)
        <main role="main" class="dialog-main">
            <x-flash />
            {{ $slot }}
        </main>
    @else
        <x-title-bar :$user :$showPane />
        @if ($showPane)
            <x-nav-pane :$user />
        @endif
        <div class="page">
            <main role="main" class="page-main">
                <x-flash />
                {{ $slot }}
            </main>
        </div>
        <div id="toastZone" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
    @endif

    @unless ($inDialog)
        <x-live-scripts />
    @endunless
    <x-app-script :data-close-label="$user ? __('Close') : null" />
    {{ $scripts ?? '' }}
</body>
</html>
