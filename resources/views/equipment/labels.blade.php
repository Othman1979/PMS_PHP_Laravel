@php
    use App\Support\Asset;
    $rtl = app()->getLocale() === 'ar';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('PrintQrLabels') }} - {{ \App\Support\Branding::name() }}</title>
    <link rel="stylesheet" href="{{ Asset::url($rtl ? 'lib/bootstrap/dist/css/bootstrap.rtl.min.css' : 'lib/bootstrap/dist/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ Asset::url('css/labels.css') }}">
    <style id="pageStyle"></style>
</head>
<body>
    <div class="toolbar">
        <button class="btn btn-warning fw-bold" id="printBtn" type="button">{{ __('Print') }} (<span id="selCount">0</span> {{ __('LabelsCount') }})</button>
        @if ($equipment->hasPages() || $departmentId)
            <span>
                <label for="deptPage">{{ __('Department') }}</label>
                <select id="deptPage" class="form-select form-select-sm">
                    <option value="{{ request()->fullUrlWithQuery(['department_id' => null, 'page' => null]) }}">{{ __('AllDepartments') }}</option>
                    @foreach ($departments as $department)
                        <option value="{{ request()->fullUrlWithQuery(['department_id' => $department->id, 'page' => null]) }}" @selected($department->id === $departmentId)>{{ $department->localized_name }}</option>
                    @endforeach
                </select>
            </span>
            @if ($equipment->hasPages())
                <span class="btn-group btn-group-sm">
                    @if ($equipment->previousPageUrl())<a class="btn btn-outline-light" href="{{ $equipment->previousPageUrl() }}">{{ __('Prev') }}</a>@endif
                    <span class="btn btn-outline-light disabled" dir="ltr">{{ $equipment->firstItem() }}–{{ $equipment->lastItem() }} / {{ number_format($equipment->total()) }}</span>
                    @if ($equipment->hasMorePages())<a class="btn btn-outline-light" href="{{ $equipment->nextPageUrl() }}">{{ __('Next') }}</a>@endif
                </span>
            @endif
        @elseif ($groups->count() > 1)
            <span>
                <label for="deptFilter">{{ __('Department') }}</label>
                <select id="deptFilter" class="form-select form-select-sm">
                    <option value="">{{ __('AllDepartments') }} ({{ $equipment->count() }})</option>
                    @foreach ($groups as $departmentId => $items)
                        <option value="{{ $departmentId }}">{{ $items->first()->department?->localized_name ?? '-' }} ({{ $items->count() }})</option>
                    @endforeach
                </select>
            </span>
        @endif
        <span class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-light" data-select="unprinted">{{ __('LabelsSelectUnprinted') }}</button>
            <button type="button" class="btn btn-outline-light" data-select="all">{{ __('SelectAll') }}</button>
            <button type="button" class="btn btn-outline-light" data-select="none">{{ __('ClearSelection') }}</button>
        </span>
        <span>
            <label for="layout">{{ __('LabelLayout') }}</label>
            <select id="layout" class="form-select form-select-sm">
                <option value="a4">{{ __('LabelLayout_A4') }}</option>
                <option value="roll">{{ __('LabelLayout_Roll') }}</option>
            </select>
        </span>
        <span id="sizeBox" hidden>
            <label for="size">{{ __('LabelSize') }}</label>
            <select id="size" class="form-select form-select-sm">
                @foreach (['100x50', '80x50', '70x40', '60x40', '50x30', '40x30'] as $size)
                    <option value="{{ $size }}" @selected($size === '60x40')>{{ str_replace('x', ' × ', $size) }} mm</option>
                @endforeach
                <option value="custom">{{ __('LabelCustom') }}</option>
            </select>
            <span id="customBox" hidden>
                <label for="lw">{{ __('LabelWidthMm') }}</label><input id="lw" type="number" min="20" max="200" class="form-control form-control-sm" value="100">
                <label for="lh">{{ __('LabelHeightMm') }}</label><input id="lh" type="number" min="15" max="200" class="form-control form-control-sm" value="50">
            </span>
        </span>
        <a class="btn btn-outline-light btn-sm" href="{{ route('equipment.index') }}">{{ __('Back') }}</a>
        <span class="hint"><span id="hint">{{ __('QrHint') }}</span> {{ __('LabelsPickHint') }}</span>
    </div>
    @foreach ($groups as $departmentId => $items)
        <section class="dept" data-dept="{{ $departmentId }}">
            <div class="dept-title">
                <input type="checkbox" class="form-check-input m-0" data-dept-toggle aria-label="{{ $items->first()->department?->localized_name }}">
                <span>{{ $items->first()->department?->localized_name ?? '-' }}</span>
                <span class="count">(<span data-dept-count>0</span> / {{ $items->count() }})</span>
            </div>
            <div class="sheet">
                @foreach ($items as $e)
                    <div class="label" data-id="{{ $e->id }}" data-code="{{ $e->code }}" data-printed="{{ $e->label_printed_at ? 1 : 0 }}">
                        <input type="checkbox" class="pick form-check-input" value="{{ $e->id }}" aria-label="{{ $e->code }}" @checked($selectAll || ! $e->label_printed_at)>
                        <span class="printed" @unless ($e->label_printed_at) hidden @endunless>{{ __('LabelPrintedOn', ['date' => $e->label_printed_at?->format('Y-m-d')]) }}</span>
                        <div class="roll-dept">{{ $e->department?->localized_name }}</div>
                        <img src="{{ $qrImages[$e->id] }}" alt="{{ $urls[$e->id] }}">
                        <div class="roll-name">{{ $e->name }}</div>
                        <span class="side-code">{{ $e->code }}</span>
                        <div class="min-w-0">
                            <div class="name">{{ $e->name }}</div>
                            <div class="code">{{ $e->code }}</div>
                            <div class="meta">{{ $e->department?->localized_name }}{{ $e->location ? ' · '.$e->location : '' }}</div>
                            <div class="scan">{{ __('Quick_LabelScan') }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
    <x-script src="js/pages/equipment-labels.js" :config="[
        'printedUrl' => route('equipment.labels.printed'),
        'nextUrl' => $equipment->hasPages() ? $equipment->url(1) : null,
        'hints' => ['a4' => __('QrHint'), 'roll' => __('LabelPrinterHint')],
        'printedOn' => __('LabelPrintedOn', ['date' => '__DATE__']),
        'confirmPrinted' => __('LabelsConfirmPrinted'),
        'noneSelected' => __('LabelsNoneSelected'),
        'error' => __('Error'),
    ]" />
</body>
</html>
