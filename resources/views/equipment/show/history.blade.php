<x-card :title="__('MaintenanceHistory')" class="mt-4">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr><th>{{ __('RequestNumber') }}</th><th>{{ __('Description') }}</th><th>{{ __('Status') }}</th><th>{{ __('Technician') }}</th><th>{{ __('Cost') }}</th><th>{{ __('CreatedAt') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($equipment->maintenanceRequests as $r)
                    <tr>
                        <td><a href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a></td>
                        <td>{{ \Illuminate\Support\Str::limit($r->description, 120) }}</td>
                        <td>{{ $r->status->toBadge() }}</td>
                        <td>{{ $r->assignedTechnician?->full_name }}</td>
                        <td>{{ number_format($r->totalCost(), 2) }}</td>
                        <td>{{ $r->created_at->format('Y-m-d') }}</td>
                    </tr>
                @empty
                    <x-empty-row cols="6" />
                @endforelse
            </tbody>
        </table>
    </div>
</x-card>
