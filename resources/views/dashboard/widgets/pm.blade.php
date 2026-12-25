<x-card :title="__('UpcomingPM')">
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
</x-card>
