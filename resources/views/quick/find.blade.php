<x-layouts.quick :title="__('QuickRequest')">
    @if ($notFound)
        <div class="alert alert-danger fw-bold">{{ __('Quick_NotFound') }}: {{ $q }}</div>
    @endif

    <p class="quick-lead">{{ __('Quick_FindTitle') }}</p>

    <button type="button" class="btn btn-primary quick-scan-btn w-100 mb-3" id="scanBtn">
        <x-icon size="22"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><rect x="7" y="7" width="4" height="4"/><rect x="13" y="7" width="4" height="4"/><rect x="7" y="13" width="4" height="4"/><path d="M13 13h4v4h-4z"/></x-icon>
        {{ __('Quick_ScanButton') }}
    </button>

    <div class="quick-scanner d-none" id="scanner">
        <video id="scanVideo" playsinline muted></video>
        <canvas id="scanCanvas" class="d-none"></canvas>
        <div class="quick-scanner-frame"></div>
        <div class="quick-scanner-hint">{{ __('Quick_ScanHint') }}</div>
        <button type="button" class="btn btn-light btn-sm quick-scanner-close" id="scanClose">{{ __('Cancel') }}</button>
    </div>
    <div class="alert alert-warning d-none" id="scanError">{{ __('Quick_CameraUnavailable') }}</div>

    <a href="{{ route('quick.general') }}" class="btn btn-outline-primary w-100 mb-3">{{ __('ReportGeneralFault') }}</a>

    <form method="get" action="{{ route('quick.find') }}" class="quick-search mb-3">
        <input type="search" name="q" value="{{ $q }}" class="form-control quick-text" placeholder="{{ __('Quick_FindPlaceholder') }}" autocomplete="off">
        <button class="btn btn-primary">{{ __('Search') }}</button>
    </form>

    @if ($q === '' && $myRequests->isNotEmpty())
        <div class="d-flex justify-content-between align-items-center">
            <h2 class="quick-step-title mb-0">{{ __('Quick_MyRequests') }}</h2>
            <a href="{{ route('quick.mine') }}" class="small fw-bold">{{ __('Quick_AllMyRequests') }}</a>
        </div>
        <x-quick-request-list :requests="$myRequests" ago />
    @endif

    @if ($results->isNotEmpty())
        @if ($q === '')
            <h2 class="quick-step-title">{{ __('Quick_MyDeptEquipment') }}</h2>
        @endif
        <div class="quick-list">
            @foreach ($results as $e)
                <a class="quick-list-item" href="{{ route('quick.show', $e->code) }}">
                    <span class="quick-list-name">{{ $e->name }}</span>
                    <span class="quick-list-meta">{{ $e->code }}{{ $e->location ? ' · '.$e->location : '' }}</span>
                </a>
            @endforeach
        </div>
    @elseif ($q !== '' && ! $notFound)
        <div class="text-muted">{{ __('NoData') }}</div>
    @endif

    <x-slot:scripts>
        <x-script src="js/pages/quick-scan.js" :config="['target' => route('quick.show', 'CODE'), 'decoder' => \App\Support\Asset::url('lib/jsqr/jsQR.js')]" />
    </x-slot:scripts>
</x-layouts.quick>
