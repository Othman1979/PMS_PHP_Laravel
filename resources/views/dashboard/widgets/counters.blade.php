<div class="row g-3 mb-4">
    @foreach ([
        ['stat-open', $stats['open'], 'OpenRequests', 'icon-blue', route('requests.index'), '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M9 12h6M9 16h6"/>'],
        ['stat-today', $stats['requestsToday'], 'RequestsToday', 'icon-blue', route('requests.index'), '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>'],
        ['stat-progress', $stats['inProgress'], 'InProgressRequests', 'icon-amber', route('requests.index', ['status' => 'InProgress']), '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>'],
        ['stat-parts', $stats['waitingParts'], 'WaitingParts', 'icon-red', route('requests.index', ['status' => 'WaitingParts']), '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>'],
        ['stat-done', $stats['completedToday'], 'CompletedToday', 'icon-green', route('requests.index', ['status' => 'Closed']), '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/>'],
        ['stat-equip', $stats['totalEquipment'], 'TotalEquipment', 'icon-cyan', route('equipment.index'), '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 15h3M1 9h3M1 15h3"/>'],
        ['stat-down', $stats['downEquipment'], 'DownEquipment', 'icon-slate', route('equipment.index'), '<path d="m10.29 3.86-8.2 14.14A2 2 0 0 0 3.82 21h16.36a2 2 0 0 0 1.73-3l-8.2-14.14a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>'],
    ] as [$id, $count, $label, $color, $url, $paths])
        <div class="col-6 col-md-4 col-lg">
            <a class="text-decoration-none text-reset" href="{{ $url }}">
                <div class="stat-card">
                    <span class="stat-icon {{ $color }}"><x-icon size="22">{!! $paths !!}</x-icon></span>
                    <span><span @class(['stat-value d-block', 'text-danger' => $id === 'stat-down']) id="{{ $id }}">{{ $count }}</span><span class="stat-label">{{ __($label) }}</span></span>
                </div>
            </a>
        </div>
    @endforeach
</div>
