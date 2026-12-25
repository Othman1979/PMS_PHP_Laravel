<x-card :title="__('SparePartsUsed')" class="mb-3">
    <div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th>{{ __('SparePart') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('UnitCost') }}</th><th>{{ __('TotalCost') }}</th></tr></thead>
            <tbody>
                @foreach ($mr->partsUsed as $p)
                    <tr>
                        <td>{{ $p->sparePart?->name }}</td>
                        <td>{{ $p->quantity }}</td>
                        <td>{{ number_format($p->unit_cost_at_use, 2) }}</td>
                        <td>{{ number_format($p->quantity * $p->unit_cost_at_use, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-card>
