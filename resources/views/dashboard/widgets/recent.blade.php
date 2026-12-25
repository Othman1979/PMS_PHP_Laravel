<div class="card mb-4">
    <div class="card-header d-flex justify-content-between">
        <strong>{{ __('RecentRequests') }}</strong>
        <a href="{{ route('requests.index') }}">{{ __('ViewAll') }}</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    @foreach (['RequestNumber', 'Description', 'Equipment', 'Department', 'Technician', 'Priority', 'Status', 'CreatedAt'] as $heading)
                        <th>{{ __($heading) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody id="recentRows">
                @forelse ($recent as $r)
                    <tr id="req-{{ $r->id }}">
                        <td><a href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a></td>
                        <td class="text-truncate" style="max-width:220px">{{ $r->description }}</td>
                        <td>{{ $r->equipment?->name ?? '-' }}</td>
                        <td>{{ $r->department?->localized_name }}</td>
                        <td>{{ $r->assignedTechnician?->full_name ?? '-' }}</td>
                        <td>{{ $r->priority->toBadge() }}</td>
                        <td>{{ $r->status->toBadge() }}</td>
                        <td>{{ $r->created_at->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <x-empty-row cols="8" class="empty-row" />
                @endforelse
            </tbody>
        </table>
    </div>
</div>
