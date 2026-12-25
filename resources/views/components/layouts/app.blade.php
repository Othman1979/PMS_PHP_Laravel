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

    @if ($user || session()->hasAny(['ok', 'err']))
        <x-script src="lib/bootstrap/dist/js/bootstrap.bundle.min.js" />
    @endif
    @if ($user)
        <x-script src="js/image-resize.js" />
        <x-script src="js/submit-once.js" />
        <x-script src="js/form-dialog.js" data-close-label="{{ __('Close') }}" />
    @endif
    @unless ($inDialog)
        <x-script src="js/push.js" data-user="{{ $user?->id }}" />
        <x-live-scripts />
    @endunless
    @if ($showPane)
        <x-script src="js/navpane.js" />
    @endif
    {{ $scripts ?? '' }}
    @if ($user)
        <x-script src="js/combo-select.js" data-empty="{{ __('NoResults') }}" />
    @endif
</body>
</html>
