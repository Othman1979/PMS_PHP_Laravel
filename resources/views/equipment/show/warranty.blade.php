<x-card :title="__('WarrantyInfo')" class="mb-3">
    <table class="table mb-0">
        <tr><th>{{ __('WarrantyStart') }}</th><td>{{ $date($equipment->warranty_start) }}</td></tr>
        <tr><th>{{ __('WarrantyEnd') }}</th><td>{{ $date($equipment->warranty_end) }}</td></tr>
        <tr><th>{{ __('WarrantyProvider') }}</th><td>{{ $equipment->warranty_provider }}</td></tr>
        <tr><th>{{ __('WarrantyNumber') }}</th><td>{{ $equipment->warranty_number }}</td></tr>
        @if ($equipment->warranty_document_url)
            <tr><th>{{ __('Attachments') }}</th><td><x-file-link :url="$equipment->warranty_document_url" /></td></tr>
        @endif
    </table>
</x-card>
