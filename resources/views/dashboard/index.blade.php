@php
    $show = fn (string $widget) => in_array($widget, $widgets, true);
    $hasSide = collect(['status_list', 'food_safety', 'warranty', 'pm'])->contains(fn ($w) => $show($w)) ;
    $chartWidgets = array_values(array_filter($widgets, fn ($w) => str_starts_with($w, 'chart_')));
@endphp
<x-layouts.app :title="__('Dashboard')">
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="d-flex align-items-center gap-2 mb-0">{{ __('Dashboard') }}
        <span id="liveBadge" class="badge rounded-pill bg-secondary fs-6 fw-normal" >
            <span class="live-dot"></span> <span id="liveText">{{ __('Offline') }}</span>
        </span>
    </h2>
    <div class="d-flex gap-2 align-items-center">
        @if ($branches->isNotEmpty())
            <form method="get" action="{{ route('home') }}">
                <select name="branch_id" class="form-select" aria-label="{{ __('Branch') }}" onchange="this.form.submit()">
                    <option value="">{{ __('AllBranches') }}</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->localized_name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
        <a class="btn btn-primary text-nowrap" href="{{ route('requests.create') }}">+ {{ __('NewRequest') }}</a>
    </div>
</div>

@if ($show('counters'))
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg">
        <a class="text-decoration-none text-reset" href="{{ route('requests.index') }}">
            <div class="stat-card">
                <span class="stat-icon icon-blue"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M9 12h6M9 16h6"/></svg></span>
                <span><span class="stat-value d-block" id="stat-open">{{ $stats['open'] }}</span><span class="stat-label">{{ __('OpenRequests') }}</span></span>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a class="text-decoration-none text-reset" href="{{ route('requests.index') }}">
            <div class="stat-card">
                <span class="stat-icon icon-blue"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
                <span><span class="stat-value d-block" id="stat-today">{{ $stats['requestsToday'] }}</span><span class="stat-label">{{ __('RequestsToday') }}</span></span>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a class="text-decoration-none text-reset" href="{{ route('requests.index', ['status' => 'InProgress']) }}">
            <div class="stat-card">
                <span class="stat-icon icon-amber"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>
                <span><span class="stat-value d-block" id="stat-progress">{{ $stats['inProgress'] }}</span><span class="stat-label">{{ __('InProgressRequests') }}</span></span>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a class="text-decoration-none text-reset" href="{{ route('requests.index', ['status' => 'WaitingParts']) }}">
            <div class="stat-card">
                <span class="stat-icon icon-red"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/></svg></span>
                <span><span class="stat-value d-block" id="stat-parts">{{ $stats['waitingParts'] }}</span><span class="stat-label">{{ __('WaitingParts') }}</span></span>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a class="text-decoration-none text-reset" href="{{ route('requests.index', ['status' => 'Closed']) }}">
            <div class="stat-card">
                <span class="stat-icon icon-green"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg></span>
                <span><span class="stat-value d-block" id="stat-done">{{ $stats['completedToday'] }}</span><span class="stat-label">{{ __('CompletedToday') }}</span></span>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a class="text-decoration-none text-reset" href="{{ route('equipment.index') }}">
            <div class="stat-card">
                <span class="stat-icon icon-cyan"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 15h3M1 9h3M1 15h3"/></svg></span>
                <span><span class="stat-value d-block" id="stat-equip">{{ $stats['totalEquipment'] }}</span><span class="stat-label">{{ __('TotalEquipment') }}</span></span>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a class="text-decoration-none text-reset" href="{{ route('equipment.index') }}">
            <div class="stat-card">
                <span class="stat-icon icon-slate"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m10.29 3.86-8.2 14.14A2 2 0 0 0 3.82 21h16.36a2 2 0 0 0 1.73-3l-8.2-14.14a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/></svg></span>
                <span><span class="stat-value d-block text-danger" id="stat-down">{{ $stats['downEquipment'] }}</span><span class="stat-label">{{ __('DownEquipment') }}</span></span>
            </div>
        </a>
    </div>
</div>
@endif

@if ($chartWidgets !== [])
<div class="row g-3 mb-4">
    @if ($show('chart_trend'))
        <div class="col-md-6 col-lg">
            <div class="card h-100">
                <div class="card-header"><strong>{{ __('Trend30Days') }}</strong></div>
                <div class="card-body"><div class="chart-box"><canvas id="chartTrend"></canvas></div></div>
            </div>
        </div>
    @endif
    @if ($show('chart_status'))
        <div class="col-md-6 col-lg">
            <div class="card h-100">
                <div class="card-header"><strong>{{ __('RequestsByStatus') }}</strong></div>
                <div class="card-body"><div class="chart-box"><canvas id="chartStatus"></canvas></div></div>
            </div>
        </div>
    @endif
    @if ($show('chart_aging'))
        <div class="col-md-6 col-lg">
            <div class="card h-100">
                <div class="card-header"><strong>{{ __('AgingOpenRequests') }}</strong></div>
                <div class="card-body"><div class="chart-box"><canvas id="chartAging"></canvas></div></div>
            </div>
        </div>
    @endif
    @if ($show('chart_department'))
        <div class="col-md-6 col-lg">
            <div class="card h-100">
                <div class="card-header"><strong>{{ __('OpenByDepartment') }}</strong></div>
                <div class="card-body"><div class="chart-box"><canvas id="chartDept"></canvas></div></div>
            </div>
        </div>
    @endif
</div>
@endif

<div class="row g-4">
    <div class="{{ $hasSide ? 'col-lg-8' : 'col-12' }}">
        @if ($show('today_cards'))
        <div class="card mb-4" data-live-reload="{{ auth()->user()->canWatchAllRequests() ? 'staff' : 'department.'.auth()->user()->department_id }}" data-live-self="*">
            @unless (auth()->user()->canWatchAllRequests())
                <span hidden data-live-reload="user.{{ auth()->id() }}" data-live-self="*"></span>
            @endunless
            <div class="card-header d-flex justify-content-between">
                <strong>{{ __('OpenRequestCards') }} ({{ $openCards->count() }})</strong>
                <a href="{{ route('requests.index') }}">{{ __('ViewAll') }}</a>
            </div>
            <div class="card-body">
                <div class="row g-3" id="todayCards">
                    @forelse ($openCards as $r)
                        <div class="col-sm-6 col-xl-4">
                            <div class="today-card position-relative h-100 rounded p-3" style="background:color-mix(in srgb, {{ $r->priority?->color ?? '#6c757d' }} 22%, #fff);border-inline-start:6px solid {{ $r->priority?->color ?? '#6c757d' }}">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <a class="fw-bold stretched-link text-reset text-nowrap" href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a>
                                    <span class="d-flex gap-1 flex-wrap justify-content-end">
                                        @if ($r->priority)<x-status-badge :status="$r->priority" />@endif
                                        <x-status-badge :status="$r->status" />
                                    </span>
                                </div>
                                <div class="fw-semibold mb-2" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">{{ $r->description }}</div>
                                <div class="small">{{ __('Department') }}: {{ $r->department?->localized_name ?? '-' }}</div>
                                <div class="small">{{ __('Equipment') }}: {{ $r->equipment?->name ?? '-' }}</div>
                                <div class="small">{{ __('Technician') }}: {{ $r->assignedTechnician?->full_name ?? '-' }}</div>
                                <div class="small text-muted mt-1">{{ $r->created_at->isToday() ? $r->created_at->format('H:i') : $r->created_at->format('Y-m-d H:i') }} · {{ $r->createdBy?->full_name }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="col-12 text-center text-muted">{{ __('NoData') }}</div>
                    @endforelse
                </div>
            </div>
        </div>
        @endif

        @if ($show('recent'))
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between">
                <strong>{{ __('RecentRequests') }}</strong>
                <a href="{{ route('requests.index') }}">{{ __('ViewAll') }}</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('RequestNumber') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th>{{ __('Equipment') }}</th>
                            <th>{{ __('Department') }}</th>
                            <th>{{ __('Technician') }}</th>
                            <th>{{ __('Priority') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('CreatedAt') }}</th>
                        </tr>
                    </thead>
                    <tbody id="recentRows">
                        @forelse ($recent as $r)
                            <tr id="req-{{ $r->id }}">
                                <td><a href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a></td>
                                <td class="text-truncate" style="max-width:220px">{{ $r->description }}</td>
                                <td class="c-equip">{{ $r->equipment?->name ?? '-' }}</td>
                                <td class="c-dept">{{ $r->department?->localized_name }}</td>
                                <td class="c-tech">{{ $r->assignedTechnician?->full_name ?? '-' }}</td>
                                <td><x-status-badge :status="$r->priority" class="prio-badge" /></td>
                                <td><x-status-badge :status="$r->status" class="status-badge" /></td>
                                <td class="c-date">{{ $r->created_at->format('Y-m-d H:i') }}</td>
                            </tr>
                        @empty
                            <tr class="empty-row"><td colspan="8" class="text-center text-muted">{{ __('NoData') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @endif

        @if ($show('critical'))
        <div id="criticalCard" class="card border-danger mb-4 {{ $critical->isEmpty() ? 'd-none' : '' }}">
            <div class="card-header bg-danger text-white"><strong>{{ __('CriticalRequests') }}</strong></div>
            <ul id="criticalList" class="list-group list-group-flush">
                @foreach ($critical as $r)
                    <li id="crit-{{ $r->id }}" class="list-group-item d-flex justify-content-between">
                        <span><a href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a> — <span class="c-desc">{{ $r->description }}</span></span>
                        <x-status-badge :status="$r->status" class="status-badge" />
                    </li>
                @endforeach
            </ul>
        </div>
        @endif

        @if ($show('technicians') && $technicianLoad->isNotEmpty())
            <div class="card mb-4">
                <div class="card-header"><strong>{{ __('TechnicianWorkload') }}</strong></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('Technician') }}</th><th>{{ __('Status_Assigned') }}</th><th>{{ __('Status_InProgress') }}</th><th>{{ __('Status_WaitingParts') }}</th><th>{{ __('Total') }}</th></tr></thead>
                        <tbody>
                            @foreach ($technicianLoad as $row)
                                <tr><td>{{ $row['name'] }}</td><td>{{ $row['waiting'] }}</td><td>{{ $row['inProgress'] }}</td><td>{{ $row['postponed'] }}</td><td class="fw-semibold">{{ $row['total'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>

    @if ($hasSide)
    <div class="col-lg-4">
        @if ($show('status_list'))
        <div class="card mb-4">
            <div class="card-header"><strong>{{ __('RequestsByStatus') }}</strong></div>
            <ul class="list-group list-group-flush">
                @foreach (\App\Enums\RequestStatus::cases() as $s)
                    <li class="list-group-item d-flex justify-content-between">
                        <x-status-badge :status="$s" />
                        <span class="fw-semibold" data-status-count="{{ $s->value }}">{{ $stats['byStatus'][$s->value] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        @endif

        @if ($foodSafety !== null && $show('food_safety'))
            @php $fsTotal = array_sum($foodSafety); $fsBranch = array_filter(['branch_id' => $branchId]); @endphp
            <div class="card mb-4 {{ $fsTotal > 0 ? 'border-danger' : '' }}">
                <div class="card-header d-flex justify-content-between align-items-center {{ $fsTotal > 0 ? 'bg-danger text-white' : '' }}">
                    <strong>{{ __('FoodSafetySection') }}</strong>
                    <a class="small {{ $fsTotal > 0 ? 'text-white' : '' }}" href="{{ route('reports.show', ['food-safety', ...$fsBranch]) }}">{{ __('Reports') }}</a>
                </div>
                <ul class="list-group list-group-flush">
                    @foreach ([
                        ['openFaults', 'OpenFoodSafetyFaults', route('requests.index', ['food_safety' => 1, ...$fsBranch]), 'bg-danger'],
                        ['awaitingRelease', 'AwaitingRelease', route('requests.index', ['status' => 'Completed', ...$fsBranch]), 'bg-warning text-dark'],
                        ['calibrationExpired', 'Calibration_Expired', route('reports.show', ['calibration', ...$fsBranch]), 'bg-danger'],
                        ['calibrationDueSoon', 'Calibration_DueSoon', route('reports.show', ['calibration', ...$fsBranch]), 'bg-warning text-dark'],
                        ['awaitingCommissioning', 'AwaitingCommissioning', route('reports.show', ['food-safety', ...$fsBranch]), 'bg-warning text-dark'],
                        ['permanentRepairOverdue', 'PermanentRepairOverdue', route('requests.index', ['overdue' => 1, ...$fsBranch]), 'bg-danger'],
                    ] as [$key, $label, $url, $class])
                        <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                            <a class="text-reset text-decoration-none" href="{{ $url }}">{{ __($label) }}</a>
                            <span class="badge {{ $foodSafety[$key] > 0 ? $class : 'bg-light text-muted' }}">{{ $foodSafety[$key] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($show('warranty'))
        <div class="card mb-4">
            <div class="card-header"><strong>{{ __('WarrantyExpiring') }}</strong></div>
            <ul class="list-group list-group-flush">
                @forelse ($warrantyExpiring as $e)
                    <li class="list-group-item d-flex justify-content-between">
                        <a href="{{ route('equipment.show', $e) }}">{{ $e->name }}</a>
                        <span class="text-danger">{{ $e->warranty_end?->format('Y-m-d') }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted">{{ __('NoData') }}</li>
                @endforelse
            </ul>
        </div>

        @endif

        @if ($show('pm'))
        <div class="card">
            <div class="card-header"><strong>{{ __('UpcomingPM') }}</strong></div>
            <ul class="list-group list-group-flush">
                @forelse ($pmDueSoon as $p)
                    <li class="list-group-item d-flex justify-content-between">
                        <span>{{ $p->equipment?->name }} — {{ $p->localized_task }}</span>
                        <span class="badge {{ $p->isOverdue() ? 'bg-danger' : 'bg-info text-dark' }}">{{ $p->next_due_date->format('Y-m-d') }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted">{{ __('NoData') }}</li>
                @endforelse
            </ul>
        </div>
        @endif
    </div>
    @endif
</div>

<x-slot:scripts>
@if ($charts !== null)
<script src="{{ asset('lib/chartjs/chart.umd.js') }}"></script>
<script>
(function () {
    if (!window.Chart) return;
    const C = @js($charts);
    const rtl = document.documentElement.dir === 'rtl';
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    const palette = ['#1c2b45', '#6c757d', '#6610f2', '#20c997', '#fd7e14', '#dc3545', '#198754', '#ffc107', '#343a40', '#adb5bd'];
    const statusColors = { New: '#1c2b45', UnderReview: '#6c757d', Assigned: '#6610f2', Accepted: '#20c997', InProgress: '#fd7e14', WaitingParts: '#dc3545', Completed: '#198754', Reopened: '#ffc107', Closed: '#343a40', Cancelled: '#adb5bd' };
    const T = @js(['created' => __('Created'), 'completed' => __('Completed'), 'open' => __('OpenRequests')]);

    document.getElementById('chartTrend') && new Chart(document.getElementById('chartTrend'), {
        type: 'line',
        data: { labels: C.trend.labels, datasets: [
            { label: T.created, data: C.trend.created, borderColor: '#1c2b45', backgroundColor: 'rgba(13,110,253,.12)', fill: true, tension: .3, pointRadius: 2 },
            { label: T.completed, data: C.trend.completed, borderColor: '#198754', backgroundColor: 'rgba(25,135,84,.12)', fill: true, tension: .3, pointRadius: 2 },
        ] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', rtl } }, scales: { x: { reverse: rtl, ticks: { maxTicksLimit: 8 } }, y: { beginAtZero: true, ticks: { precision: 0 }, position: rtl ? 'right' : 'left' } } }
    });

    const statusData = byStatus => C.status.keys.map(k => byStatus[k] || 0);
    const statusChart = document.getElementById('chartStatus') && new Chart(document.getElementById('chartStatus'), {
        type: 'doughnut',
        data: { labels: C.status.labels, datasets: [{ data: statusData(@js($stats['byStatus'])), backgroundColor: C.status.keys.map(k => statusColors[k] || '#999') }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '60%', plugins: { legend: { display: false } } }
    });
    window.CmmsCharts = {
        status(byStatus) { if (!statusChart) return; statusChart.data.datasets[0].data = statusData(byStatus); statusChart.update(); }
    };

    document.getElementById('chartAging') && new Chart(document.getElementById('chartAging'), {
        type: 'bar',
        data: { labels: C.aging.labels, datasets: [{ label: T.open, data: C.aging.values, backgroundColor: ['#198754', '#1c2b45', '#fd7e14', '#dc3545'] }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { reverse: rtl }, y: { beginAtZero: true, ticks: { precision: 0 }, position: rtl ? 'right' : 'left' } } }
    });
    const wrapLabel = function (v) {
        const ctx = this.ctx, budget = this.chart.width * 0.5 - 14;
        ctx.font = Chart.helpers.toFont(this.options.ticks.font).string;
        const fits = t => ctx.measureText(t).width <= budget;
        const words = [];
        for (const w of String(this.getLabelForValue(v)).split(/\s+/)) {
            let rest = w;
            while (rest && !fits(rest)) { let n = rest.length - 1; while (n > 1 && !fits(rest.slice(0, n))) n--; words.push(rest.slice(0, n)); rest = rest.slice(n); }
            if (rest) words.push(rest);
        }
        const lines = [];
        let line = '';
        for (const w of words) { const t = line ? line + ' ' + w : w; if (line && !fits(t)) { lines.push(line); line = w; } else { line = t; } }
        if (line) lines.push(line);
        if (lines.length > 2) { let t = lines[1]; while (t && !fits(t + '…')) t = t.slice(0, -1); lines.length = 2; lines[1] = t + '…'; }
        return lines;
    };
    document.getElementById('chartDept') && new Chart(document.getElementById('chartDept'), {
        type: 'bar',
        data: { labels: C.departments.labels, datasets: [{ label: T.open, data: C.departments.values, backgroundColor: palette }] },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 }, reverse: rtl }, y: { position: rtl ? 'right' : 'left', ticks: { callback: wrapLabel } } } }
    });
})();
</script>
@endif
<script>
(function () {
    const T = @js(['newRequest' => __('NewRequest'), 'updated' => __('RequestUpdated'), 'view' => __('ViewDetails'), 'live' => __('Live'), 'offline' => __('Offline')]);
    const BRANCH_DEPARTMENTS = @js($branchDepartmentIds);
    const STATS_URL = @js(route('dashboard.stats', array_filter(['branch_id' => $branchId])));
    const RECENT_MAX = 8;
    const POLL_SLOW = 60000, POLL_FAST = 15000;
    const CHANNEL = @js(auth()->user()->canWatchAllRequests() ? 'staff' : 'department.'.auth()->user()->department_id);
    const live = window.CmmsLive;
    const L = live ? live.L : (x => (x && typeof x === 'object') ? (x[document.documentElement.lang] ?? '') : (x ?? ''));
    let since = @js($now);
    let pollTimer = null;

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function showToast(title, d) {
        const zone = document.getElementById('toastZone');
        if (!zone) return;
        const el = document.createElement('div');
        el.className = 'toast';
        el.setAttribute('role', 'alert');
        el.innerHTML =
            '<div class="toast-header"><strong class="me-auto">' + esc(title) + '</strong>' +
            '<button type="button" class="btn-close" data-bs-dismiss="toast"></button></div>' +
            '<div class="toast-body">' + esc(d.requestNumber) + ' — ' + esc(d.description) + '<br>' +
            '<a href="' + esc(d.detailsUrl) + '">' + esc(T.view) + '</a></div>';
        zone.appendChild(el);
        const toast = new bootstrap.Toast(el, { delay: 7000 });
        el.addEventListener('hidden.bs.toast', () => el.remove());
        toast.show();
    }

    function setBadge(el, cls, label, base, style) {
        el.className = 'badge ' + base + ' ' + cls;
        el.textContent = label;
        el.style.cssText = style || '';
    }

    function flash(el) {
        el.classList.remove('row-flash');
        void el.offsetWidth;
        el.classList.add('row-flash');
    }

    function upsertRow(d) {
        const tbody = document.getElementById('recentRows');
        if (!tbody) return;
        tbody.querySelector('.empty-row')?.remove();
        let tr = document.getElementById('req-' + d.id);
        if (!tr) {
            if (!d.isNew) return;
            tr = document.createElement('tr');
            tr.id = 'req-' + d.id;
            tr.innerHTML =
                '<td><a href="' + esc(d.detailsUrl) + '"></a></td>' +
                '<td class="text-truncate" style="max-width:220px"></td>' +
                '<td class="c-equip"></td><td class="c-dept"></td><td class="c-tech"></td>' +
                '<td><span class="badge prio-badge"></span></td>' +
                '<td><span class="badge status-badge"></span></td>' +
                '<td class="c-date"></td>';
            tbody.prepend(tr);
            while (tbody.rows.length > RECENT_MAX) tbody.lastElementChild.remove();
        }
        tr.querySelector('td a').textContent = d.requestNumber;
        tr.cells[1].textContent = d.description;
        tr.querySelector('.c-equip').textContent = d.equipment || '-';
        tr.querySelector('.c-dept').textContent = L(d.department) || '-';
        tr.querySelector('.c-tech').textContent = d.technician || '-';
        setBadge(tr.querySelector('.prio-badge'), d.priorityBadge, L(d.priorityLabel), 'prio-badge', d.priorityStyle);
        setBadge(tr.querySelector('.status-badge'), d.statusBadge, L(d.statusLabel), 'status-badge');
        tr.querySelector('.c-date').textContent = d.createdAt;
        flash(tr);
    }

    function upsertCritical(d) {
        const card = document.getElementById('criticalCard');
        const list = document.getElementById('criticalList');
        if (!card || !list) return;
        let li = document.getElementById('crit-' + d.id);
        const active = d.priorityCritical && d.status !== 'Closed' && d.status !== 'Cancelled';
        if (!active) {
            li?.remove();
        } else {
            if (!li) {
                li = document.createElement('li');
                li.id = 'crit-' + d.id;
                li.className = 'list-group-item d-flex justify-content-between';
                li.innerHTML = '<span><a href="' + esc(d.detailsUrl) + '">' + esc(d.requestNumber) + '</a> — <span class="c-desc"></span></span>' +
                               '<span class="badge status-badge"></span>';
                list.prepend(li);
            }
            li.querySelector('.c-desc').textContent = d.description;
            setBadge(li.querySelector('.status-badge'), d.statusBadge, L(d.statusLabel), 'status-badge');
            flash(li);
        }
        card.classList.toggle('d-none', list.children.length === 0);
    }

    function setLive(on) {
        const b = document.getElementById('liveBadge');
        b.className = 'badge rounded-pill fs-6 fw-normal ' + (on ? 'bg-success' : 'bg-secondary');
        document.getElementById('liveText').textContent = on ? T.live : T.offline;
    }

    const seen = new Set();
    async function poll() {
        try {
            const res = await fetch(STATS_URL + (STATS_URL.includes('?') ? '&' : '?') + 'since=' + encodeURIComponent(since), { cache: 'no-store', headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error(res.status);
            const s = await res.json();
            setLive(true);
            since = s.now;
            const map = { 'stat-open': s.open, 'stat-today': s.requestsToday, 'stat-progress': s.inProgress, 'stat-parts': s.waitingParts,
                          'stat-done': s.completedToday, 'stat-equip': s.totalEquipment, 'stat-down': s.downEquipment };
            for (const [id, v] of Object.entries(map)) {
                const el = document.getElementById(id);
                if (el && el.textContent != String(v)) { el.textContent = v; flash(el); }
            }
            document.querySelectorAll('[data-status-count]').forEach(el => {
                const v = String((s.byStatus || {})[el.dataset.statusCount] ?? 0);
                if (el.textContent !== v) { el.textContent = v; flash(el); }
            });
            if (window.CmmsCharts) window.CmmsCharts.status(s.byStatus || {});
            for (const d of s.changes) {
                if (seen.has(d.id + ':' + d.updatedAt)) continue;
                showToast(d.isNew ? T.newRequest : T.updated + ' — ' + L(d.statusLabel), d);
                upsertRow(d);
                upsertCritical(d);
            }
        } catch {
            setLive(false);
        }
    }

    function schedule(ms) {
        clearInterval(pollTimer);
        pollTimer = setInterval(() => { if (!document.hidden) poll(); }, ms);
    }

    setLive(true);
    schedule(POLL_FAST);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

    // WebSocket path: changes arrive instantly; polling stays as a slow safety net and refreshes the counters.
    if (live && live.enabled) {
        let refresh = null;
        live.on(CHANNEL, 'request.changed', d => {
            if (BRANCH_DEPARTMENTS && !BRANCH_DEPARTMENTS.includes(d.departmentId)) return;
            seen.add(d.id + ':' + d.updatedAt);
            showToast(d.isNew ? T.newRequest : T.updated + ' — ' + L(d.statusLabel), d);
            upsertRow(d);
            upsertCritical(d);
            clearTimeout(refresh);
            refresh = setTimeout(poll, 400);
        });
        live.onState(on => { setLive(true); schedule(on ? POLL_SLOW : POLL_FAST); });
    }
})();
</script>
</x-slot:scripts>
</x-layouts.app>
