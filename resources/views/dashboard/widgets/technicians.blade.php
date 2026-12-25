@if ($technicianLoad->isNotEmpty())
    <x-card :title="__('TechnicianWorkload')" class="mb-4">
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
    </x-card>
@endif
