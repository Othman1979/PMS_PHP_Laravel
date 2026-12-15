@php $rtl = app()->getLocale() === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('PrintQrLabels') }} - {{ \App\Support\Branding::name() }}</title>
    <link rel="stylesheet" href="{{ asset('lib/bootstrap/dist/css/'.($rtl ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css')) }}">
    <style>
        @font-face { font-family: "Noto Kufi Arabic"; font-weight: 100 900; font-display: swap; src: url("{{ asset('fonts/noto-kufi-arabic/NotoKufiArabic-arabic.woff2') }}") format("woff2"); unicode-range: U+0600-06FF, U+0750-077F, U+0870-088E, U+0890-0891, U+0897-08E1, U+08E3-08FF, U+200C-200E, U+FB50-FDFF, U+FE70-FE74, U+FE76-FEFC; }
        :root { --lw: 100mm; --lh: 50mm; }
        body { background: #eef2f7; font-family: "Noto Kufi Arabic", "Segoe UI", system-ui, Tahoma, Arial, sans-serif; }
        .toolbar { position: sticky; top: 0; background: #0f172a; color: #fff; padding: .6rem 1rem; display: flex; flex-wrap: wrap; gap: .6rem 1rem; align-items: center; z-index: 5; }
        .toolbar .form-select, .toolbar .form-control { width: auto; display: inline-block; }
        .toolbar .form-control { width: 5.5rem; }
        .toolbar label { font-size: .85rem; opacity: .85; margin-inline-end: .3rem; }
        .hint { font-size: .8rem; opacity: .75; flex-basis: 100%; }
        .toolbar .btn-group .btn { font-size: .8rem; }

        .dept-title { display: flex; align-items: center; gap: .6rem; margin: 1cm 1cm -.5cm; font-weight: 800; font-size: 1.1rem; color: #0f172a; }
        .dept-title .count { font-weight: 600; font-size: .85rem; color: #475569; }
        .dept[hidden] { display: none !important; }
        .label { position: relative; cursor: pointer; transition: opacity .15s; }
        .label .pick { position: absolute; top: .2cm; inset-inline-end: .2cm; width: 1.2rem; height: 1.2rem; margin: 0; cursor: pointer; }
        .label .printed { position: absolute; bottom: .15cm; inset-inline-end: .25cm; font-size: .7rem; font-weight: 700; color: #166534; background: #dcfce7; border-radius: 1rem; padding: 0 .4rem; }
        .label.off { opacity: .35; border-style: dotted; }
        .label:not(.off) { border-color: #0f172a; border-style: solid; }

        .sheet { display: grid; grid-template-columns: repeat(auto-fill, minmax(8.5cm, 1fr)); gap: .5cm; padding: 1cm; }
        .label { background: #fff; border: 2px dashed #94a3b8; border-radius: .4cm; padding: .4cm; display: flex; gap: .4cm; align-items: center; break-inside: avoid; page-break-inside: avoid; overflow: hidden; }
        .label img { width: 3.6cm; height: 3.6cm; flex-shrink: 0; }
        .label .name { font-weight: 800; font-size: 1.05rem; line-height: 1.25; }
        .label .code { font-family: monospace; font-weight: 700; font-size: 1rem; direction: ltr; unicode-bidi: isolate; }
        .label .meta { color: #475569; font-size: .8rem; }
        .label .scan { margin-top: .25cm; background: #f59e0b; color: #0f172a; font-weight: 800; border-radius: .2cm; padding: .12cm .25cm; font-size: .85rem; display: inline-block; }

        /* Label-printer mode: each label is exactly one page of the roll. */
        body.roll .sheet { display: flex; flex-direction: column; align-items: center; gap: .4cm; padding: .6cm; }
        /* Roll labels stack department (top), QR (middle, fills the free height) and equipment name (bottom, 16pt). */
        .label .roll-dept, .label .roll-name, .label .side-code { display: none; }
        body.roll .label { width: var(--lw); height: var(--lh); border-radius: 0; border: 1px solid #94a3b8; padding: 1.5mm 2mm; box-sizing: border-box; display: grid; grid-template-rows: auto minmax(0, 1fr) auto; justify-items: center; align-items: center; gap: .8mm; text-align: center; }
        body.roll .label { overflow: visible; }
        body.roll .label .pick { top: 50%; transform: translateY(-50%); inset-inline-end: calc(100% + 3mm); }
        body.roll .label .printed { bottom: auto; top: calc(50% + .2rem); inset-inline-end: auto; inset-inline-start: calc(100% + 3mm); white-space: nowrap; }
        body.roll .label .side-code { display: block; position: absolute; bottom: calc(50% - .1rem); inset-inline-start: calc(100% + 3mm); font-family: monospace; font-weight: 700; font-size: .8rem; white-space: nowrap; unicode-bidi: plaintext; }
        body.roll .label .min-w-0 { display: none; }
        body.roll .label img { width: auto; height: 100%; max-width: 100%; min-height: 0; aspect-ratio: 1; }
        body.roll .label .roll-dept { display: block; max-width: 100%; font-weight: 800; font-size: min(10pt, calc(var(--lh) * .088)); line-height: 1.2; white-space: nowrap; overflow: hidden; }
        @media (max-width: 576px) {
            body.roll .sheet { align-items: safe center; }
            body.roll .label { margin-bottom: 1.6rem; }
            body.roll .label .pick { top: calc(100% + 1.5mm); transform: none; inset-inline-end: auto; inset-inline-start: 0; }
            body.roll .label .side-code { bottom: auto; top: calc(100% + 1.5mm); inset-inline-start: 1.8rem; }
            body.roll .label .printed { top: calc(100% + 1.5mm); inset-inline-start: auto; inset-inline-end: 0; }
        }
        body.roll .label .roll-name { display: -webkit-box; max-width: 100%; font-weight: 800; font-size: min(16pt, calc(var(--lh) * .141)); line-height: 1.15; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

        @media print {
            body { background: #fff; }
            .toolbar, .label .pick, .label .printed, .label .side-code { display: none !important; }
            .label.off, .dept.empty { display: none !important; }
            .label:not(.off) { border-style: dashed; }
            .dept-title { margin: 0 0 .3cm; font-size: .9rem; }
            .dept-title .count, .dept-title input { display: none; }
            .dept.page-break { break-before: page; page-break-before: always; }
            body.roll .dept-title { display: none; }
            .sheet { padding: 0; gap: .4cm; grid-template-columns: repeat(2, 1fr); }
            .label { border-color: #64748b; }
            body.roll .sheet { display: block; padding: 0; }
            body.roll .label { margin: 0; border: 0; overflow: hidden; page-break-after: always; break-after: page; }
            body.roll .label:last-child { page-break-after: auto; break-after: auto; }
        }
    </style>
    <style id="pageStyle"></style>
</head>
<body>
    <div class="toolbar">
        <button class="btn btn-warning fw-bold" id="printBtn" type="button">{{ __('Print') }} (<span id="selCount">0</span> {{ __('LabelsCount') }})</button>
        @if ($groups->count() > 1)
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
                <option value="100x50">100 × 50 mm</option>
                <option value="80x50">80 × 50 mm</option>
                <option value="70x40">70 × 40 mm</option>
                <option value="60x40" selected>60 × 40 mm</option>
                <option value="50x30">50 × 30 mm</option>
                <option value="40x30">40 × 30 mm</option>
                <option value="custom">{{ __('LabelCustom') }}</option>
            </select>
            <span id="customBox" hidden>
                <label for="lw">{{ __('LabelWidthMm') }}</label><input id="lw" type="number" min="20" max="200" class="form-control form-control-sm" value="100">
                <label for="lh">{{ __('LabelHeightMm') }}</label><input id="lh" type="number" min="15" max="200" class="form-control form-control-sm" value="50">
            </span>
        </span>
        <a class="btn btn-outline-light btn-sm" href="javascript:history.back()">{{ __('Back') }}</a>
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
    <script>
        (function () {
            var KEY = 'cmms.labels';
            var layout = document.getElementById('layout'), size = document.getElementById('size');
            var lw = document.getElementById('lw'), lh = document.getElementById('lh');
            var sizeBox = document.getElementById('sizeBox'), customBox = document.getElementById('customBox');
            var pageStyle = document.getElementById('pageStyle'), hint = document.getElementById('hint');
            var hints = { a4: @json(__('QrHint')), roll: @json(__('LabelPrinterHint')) };

            try {
                var saved = JSON.parse(localStorage.getItem(KEY) || '{}');
                if (saved.layout) layout.value = saved.layout;
                if (saved.size) size.value = saved.size;
                if (saved.w) lw.value = saved.w;
                if (saved.h) lh.value = saved.h;
            } catch (e) {}

            function apply() {
                var roll = layout.value === 'roll';
                var w, h;
                if (size.value === 'custom') { w = +lw.value || 100; h = +lh.value || 50; }
                else { var p = size.value.split('x'); w = +p[0]; h = +p[1]; }

                sizeBox.hidden = !roll;
                customBox.hidden = size.value !== 'custom';
                document.body.classList.toggle('roll', roll);
                document.documentElement.style.setProperty('--lw', w + 'mm');
                document.documentElement.style.setProperty('--lh', h + 'mm');
                pageStyle.textContent = roll ? '@page { size: ' + w + 'mm ' + h + 'mm; margin: 0; }' : '@page { size: A4; margin: 10mm; }';
                hint.textContent = hints[roll ? 'roll' : 'a4'];
                try { localStorage.setItem(KEY, JSON.stringify({ layout: layout.value, size: size.value, w: lw.value, h: lh.value })); } catch (e) {}
                fitCodes(roll);
            }

            // Shrinks the department name until it fits on one line of the roll label instead of being clipped.
            function fitCodes(roll) {
                document.querySelectorAll('.label .roll-dept').forEach(function (code) {
                    code.style.fontSize = '';
                    if (!roll) return;
                    var px = parseFloat(getComputedStyle(code).fontSize);
                    while (code.scrollWidth > code.clientWidth && px > 5) {
                        px -= 0.5;
                        code.style.fontSize = px + 'px';
                    }
                });
            }

            [layout, size, lw, lh].forEach(function (el) { el.addEventListener('change', apply); el.addEventListener('input', apply); });
            apply();
            window.addEventListener('beforeprint', function () { fitCodes(document.body.classList.contains('roll')); });
        })();

        (function () {
            var depts = Array.prototype.slice.call(document.querySelectorAll('.dept'));
            var labels = Array.prototype.slice.call(document.querySelectorAll('.label'));
            var deptFilter = document.getElementById('deptFilter');
            var selCount = document.getElementById('selCount');
            var printedText = @json(__('LabelPrintedOn', ['date' => '__DATE__']));
            var confirmText = @json(__('LabelsConfirmPrinted'));
            var printing = false;

            function box(label) { return label.querySelector('.pick'); }
            function visible(el) { return !el.closest('.dept').hidden; }
            function selected() { return labels.filter(function (l) { return visible(l) && box(l).checked; }); }

            function refresh() {
                var firstShown = true;
                depts.forEach(function (d) {
                    var own = labels.filter(function (l) { return l.closest('.dept') === d; });
                    var n = own.filter(function (l) { return box(l).checked; }).length;
                    var toggle = d.querySelector('[data-dept-toggle]');
                    toggle.checked = n > 0 && n === own.length;
                    toggle.indeterminate = n > 0 && n < own.length;
                    d.querySelector('[data-dept-count]').textContent = n;
                    d.classList.toggle('empty', n === 0);
                    d.classList.toggle('page-break', !d.hidden && n > 0 && !firstShown);
                    if (!d.hidden && n > 0) firstShown = false;
                });
                labels.forEach(function (l) { l.classList.toggle('off', !box(l).checked); });
                selCount.textContent = selected().length;
            }

            labels.forEach(function (l) {
                l.addEventListener('click', function (e) {
                    if (e.target !== box(l)) box(l).checked = !box(l).checked;
                    refresh();
                });
            });
            depts.forEach(function (d) {
                d.querySelector('[data-dept-toggle]').addEventListener('change', function (e) {
                    d.querySelectorAll('.pick').forEach(function (b) { b.checked = e.target.checked; });
                    refresh();
                });
            });
            document.querySelectorAll('[data-select]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var mode = btn.getAttribute('data-select');
                    labels.filter(visible).forEach(function (l) {
                        box(l).checked = mode === 'all' || (mode === 'unprinted' && l.getAttribute('data-printed') !== '1');
                    });
                    refresh();
                });
            });
            if (deptFilter) {
                deptFilter.addEventListener('change', function () {
                    depts.forEach(function (d) { d.hidden = deptFilter.value !== '' && d.getAttribute('data-dept') !== deptFilter.value; });
                    refresh();
                });
            }

            document.getElementById('printBtn').addEventListener('click', function () {
                if (selected().length === 0) { alert(@json(__('LabelsNoneSelected'))); return; }
                window.print();
            });
            window.addEventListener('beforeprint', function () { printing = selected().length > 0; });
            window.addEventListener('afterprint', function () {
                if (!printing) return;
                printing = false;
                var done = selected();
                setTimeout(function () {
                    if (!confirm(confirmText.replace(':count', done.length))) return;
                    var body = JSON.stringify({ labels: done.map(function (l) {
                        return { id: Number(l.getAttribute('data-id')), code: l.getAttribute('data-code') };
                    }) });
                    fetch(@json(route('equipment.labels.printed')), {
                        method: 'POST', body: body, credentials: 'same-origin',
                        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' }
                    }).then(function (r) { return r.ok ? r.json() : Promise.reject(r); }).then(function (res) {
                        done.filter(function (l) { return res.ids.indexOf(Number(l.getAttribute('data-id'))) !== -1; }).forEach(function (l) {
                            l.setAttribute('data-printed', '1');
                            var badge = l.querySelector('.printed');
                            badge.textContent = printedText.replace('__DATE__', res.date);
                            badge.hidden = false;
                            box(l).checked = false;
                        });
                        refresh();
                    }).catch(function () { alert(@json(__('Error'))); });
                }, 300);
            });
            refresh();
        })();
    </script>
</body>
</html>
