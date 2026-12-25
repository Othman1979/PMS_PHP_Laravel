<x-card :title="__('EquipmentInfo')">
    <table class="table mb-0">
        <tr><th>{{ __('Code') }}</th><td><code>{{ $equipment->code }}</code></td></tr>
        <tr><th>{{ __('Category') }}</th><td>{{ $equipment->category->label() }}</td></tr>
        <tr><th>{{ __('Department') }}</th><td>{{ $equipment->department?->localized_name }}</td></tr>
        <tr><th>{{ __('Location') }}</th><td>{{ $equipment->location }}</td></tr>
        <tr><th>{{ __('Status') }}</th><td>{{ $equipment->status->toBadge() }} @include('equipment._food-safety-badges', ['equipment' => $equipment, 'calibration' => false])</td></tr>
        @foreach ([
            'Manufacturer' => $equipment->manufacturer,
            'Model' => $equipment->model,
            'SerialNumber' => $equipment->serial_number,
            'PurchaseDate' => $date($equipment->purchase_date),
            'Vendor' => $equipment->vendor,
            'PurchasePrice' => $equipment->purchase_price !== null ? number_format($equipment->purchase_price, 2) : '',
            'LastMaintenance' => $date($equipment->last_maintenance_date),
            'NextMaintenance' => $date($equipment->next_maintenance_date),
        ] as $label => $value)
            <tr><th>{{ __($label) }}</th><td>{{ $value }}</td></tr>
        @endforeach
        @if ($equipment->manual_file_url)
            <tr><th>{{ __('Manual') }}</th><td><x-file-link :url="$equipment->manual_file_url" /></td></tr>
        @endif
        @if ($equipment->photo_url)
            <tr><th>{{ __('Attachments') }}</th><td><a href="{{ $equipment->photo_url }}" target="_blank"><img src="{{ $equipment->photo_url }}" alt="" loading="lazy" style="max-height:120px" class="img-thumbnail"></a></td></tr>
        @endif
    </table>
</x-card>
