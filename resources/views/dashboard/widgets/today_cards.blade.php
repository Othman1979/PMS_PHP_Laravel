<div class="card mb-4" data-live-reload="{{ $channel }}" data-live-self="*">
    @unless ($user->canWatchAllRequests())
        <span hidden data-live-reload="user.{{ $user->id }}" data-live-self="*"></span>
    @endunless
    <div class="card-header d-flex justify-content-between">
        <strong>{{ __('OpenRequestCards') }} ({{ number_format($openCardsTotal) }})</strong>
        <a href="{{ route('requests.index') }}">{{ __('ViewAll') }}</a>
    </div>
    <div class="card-body">
        <div class="row g-3" id="todayCards">
            @forelse ($openCards as $r)
                @php $color = $r->priority?->color ?? '#6c757d'; @endphp
                <div class="col-sm-6 col-xl-4">
                    <div class="today-card position-relative h-100 rounded p-3" style="background:color-mix(in srgb, {{ $color }} 22%, #fff);border-inline-start:6px solid {{ $color }}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <a class="fw-bold stretched-link text-reset text-nowrap" href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a>
                            <span class="d-flex gap-1 flex-wrap justify-content-end">
                                @if ($r->priority){{ $r->priority->toBadge() }}@endif
                                {{ $r->status->toBadge() }}
                            </span>
                        </div>
                        <div class="fw-semibold mb-2" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">{{ $r->description }}</div>
                        <div class="small">{{ __('Department') }}: {{ $r->department?->localized_name ?? '-' }}</div>
                        <div class="small">{{ __('Equipment') }}: {{ $r->equipment?->name ?? '-' }}</div>
                        <div class="small">{{ __('Technician') }}: {{ $r->assignedTechnician?->full_name ?? '-' }}</div>
                        <div class="small text-muted mt-1">{{ $r->created_at->format($r->created_at->isToday() ? 'H:i' : 'Y-m-d H:i') }} · {{ $r->createdBy?->full_name }}</div>
                    </div>
                </div>
            @empty
                <div class="col-12 text-center text-muted">{{ __('NoData') }}</div>
            @endforelse
        </div>
    </div>
</div>
