<x-card :title="__('WarrantyExpiring')" class="mb-4">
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
</x-card>
