<x-card :title="__('RequestsByStatus')" class="mb-4">
    <ul class="list-group list-group-flush">
        @foreach (\App\Enums\RequestStatus::cases() as $s)
            <li class="list-group-item d-flex justify-content-between">
                {{ $s->toBadge() }}
                <span class="fw-semibold" data-status-count="{{ $s->value }}">{{ $stats['byStatus'][$s->value] }}</span>
            </li>
        @endforeach
    </ul>
</x-card>
