<x-layouts.app :title="__('MyTasks')">
    <h2 class="h4 mb-3" data-live-reload="technician.{{ auth()->id() }}">{{ __('MyTasks') }} <span class="badge bg-primary">{{ $tasks->count() }}</span></h2>

    @if ($tasks->isEmpty())
        <div class="alert alert-light border">{{ __('NoTasks') }}</div>
    @endif

    <div class="row g-3 mb-4">
        @foreach ($tasks as $r)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card h-100 shadow-sm position-relative">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <a href="{{ route('requests.show', $r) }}" class="fw-bold text-reset text-decoration-none stretched-link">{{ $r->request_number }}</a>
                            {{ $r->priority->toBadge() }}
                        </div>
                        <div class="mb-2">{{ $r->status->toBadge() }} <x-due-badge :request="$r" /></div>
                        <div class="fw-semibold">{{ $r->equipment?->name ?? __('GeneralFault') }}</div>
                        <div class="small text-muted mb-2">{{ $r->department?->localized_name }} · {{ $r->equipment?->location ?? $r->location }}</div>
                        <div class="small mb-2">{{ $r->isLeadTechnician(auth()->user()) ? __('LeadTechnician') : __('Participant') }}</div>
                        <p class="mb-2">{{ \Illuminate\Support\Str::limit($r->description, 140) }}</p>
                        <small class="text-muted">{{ __('AssignedAt') }}: <bdi dir="ltr" class="text-nowrap">{{ $r->assigned_at?->format('Y-m-d H:i') }}</bdi> ({{ str_replace('{0}', $r->created_at->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]), __('ElapsedSince')) }})</small>
                    </div>
                    <div class="card-footer bg-transparent">
                        @if ($r->status === \App\Enums\RequestStatus::Assigned && $r->isLeadTechnician(auth()->user()))
                            <x-post-button :action="route('requests.accept-start', $r)" form-class="position-relative z-2" class="btn btn-warning w-100">▶ {{ __('AcceptAndStart') }}</x-post-button>
                        @else
                            <span class="btn btn-primary w-100">{{ __('OpenTask') }}</span>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if ($recentDone->isNotEmpty())
        <h3 class="h6 text-muted">{{ __('RecentlyCompleted') }}</h3>
        <div class="list-group">
            @foreach ($recentDone as $r)
                <a href="{{ route('requests.show', $r) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <span>{{ $r->request_number }} — {{ $r->equipment?->name ?? $r->department?->localized_name }}</span>
                    {{ $r->status->toBadge() }}
                </a>
            @endforeach
        </div>
    @endif
</x-layouts.app>
