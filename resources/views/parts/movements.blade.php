@php
    $partLink = \App\Support\RowLinks::to('parts.movements', 'spare_part_id');
    $receiptLink = \App\Support\RowLinks::to('receipts.show');
    $requestLink = \App\Support\RowLinks::to('requests.show');
    $typeBadges = [];
    foreach (\App\Enums\StockMovementType::cases() as $case) {
        $typeBadges[$case->value] = $case->toBadge();
    }
@endphp
<x-layouts.app :title="__('StockMovements')">
    <x-page-header :title="__('StockMovements').($part ? ' — '.$part->name : '')" class="flex-wrap gap-2">
        <button class="btn btn-outline-secondary" onclick="window.print()">{{ __('Print') }}</button>
    </x-page-header>

    @if ($part)
        <div class="alert alert-light border">
            {{ __('PartNumber') }}: {{ $part->part_number ?? '-' }} · {{ __('Manufacturer') }}: {{ $part->manufacturer ?? '-' }} ·
            <strong>{{ __('InStock') }}: {{ $part->quantity }} {{ $part->unit }}</strong> · {{ __('UnitCost') }}: {{ number_format($part->unit_cost, 2) }}
        </div>
    @endif

    <form method="get" class="card card-body mb-3">
        <div class="row g-2 align-items-end">
            <x-form.select name="spare_part_id" :label="__('SparePart')" label-class="mb-1" :options="$parts" :value="$partId" placeholder="—" wrap="col-12 col-md-3" />
            <x-form.select name="type" :label="__('MovementType')" label-class="mb-1" :options="\App\Enums\StockMovementType::cases()" :value="$type" placeholder="—" wrap="col-6 col-md-2" />
            <x-form.input name="from" :label="__('From')" label-class="mb-1" type="date" :value="$from" wrap="col-6 col-md-2" />
            <x-form.input name="to" :label="__('To')" label-class="mb-1" type="date" :value="$to" wrap="col-6 col-md-2" />
            <div class="col-6 col-md-auto"><button class="btn btn-primary w-100">{{ __('Filter') }}</button></div>
        </div>
    </form>

    <div class="row g-3 mb-3">
        @foreach ([['TotalReceivedValue', $totalReceived, 'text-success'], ['TotalIssuedValue', $totalIssued, 'text-danger']] as [$label, $total, $color])
            <div class="col-6 col-md-3">
                <div class="card card-body text-center">
                    <div class="small text-muted">{{ __($label) }}</div>
                    <div class="fs-4 {{ $color }}">{{ number_format($total, 2) }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>{{ __('Date') }}</th><th>{{ __('SparePart') }}</th><th>{{ __('MovementType') }}</th><th>{{ __('Quantity') }}</th>
                    <th>{{ __('UnitCost') }}</th><th>{{ __('BalanceAfter') }}</th><th>{{ __('Reference') }}</th><th>{{ __('By') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($movements as $m)
                    <tr>
                        <td class="text-nowrap">{{ substr($m->date, 0, 16) }}</td>
                        <td><a href="{{ $partLink($m->spare_part_id) }}">{{ $m->part }}</a></td>
                        <td>{{ $typeBadges[$m->type] }}</td>
                        <td dir="ltr" class="text-end">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</td>
                        <td>{{ number_format($m->unit_cost, 2) }}</td>
                        <td>{{ $m->balance_after }}</td>
                        <td class="small">
                            @if ($m->goods_receipt_id)
                                <a href="{{ $receiptLink($m->goods_receipt_id) }}">{{ $m->receipt }}</a>
                                <span>({{ $m->purchase }}) {{ $m->supplier }}</span>
                            @elseif ($m->maintenance_request_id)
                                <a href="{{ $requestLink($m->maintenance_request_id) }}">{{ $m->request_number }}</a>
                                <span>{{ $m->equipment }} — {{ $departments[$m->department_id] }}</span>
                            @elseif ($m->note)
                                {{ __($m->note) }}
                            @endif
                        </td>
                        <td class="small">{{ $m->user }}</td>
                    </tr>
                @empty
                    <x-empty-row cols="8" />
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
