@php
    $rows = old('items', $pr->items->map(fn ($i) => [
        'spare_part_id' => $i->spare_part_id,
        'part_name' => $i->part_name,
        'part_number' => $i->part_number,
        'manufacturer' => $i->sparePart?->manufacturer,
        'unit' => $i->unit,
        'quantity' => $i->quantity,
        'unit_price' => $i->estimated_unit_price,
    ])->all());
@endphp
<x-layouts.app :title="__('GoodsReceipt')" dialog-size="lg">
    <x-page-header :title="__('GoodsReceipt').' — '.$pr->number" title-class="h4" class="flex-wrap gap-2">
        <a href="{{ route('purchases.show', $pr) }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
    </x-page-header>

    <form method="post" action="{{ route('purchases.receive.store', $pr) }}" enctype="multipart/form-data">
        @csrf
        <div class="row g-3 mb-3">
            <x-form.input name="supplier" :label="__('Supplier')" wrap="col-md-4" maxlength="200" />
            <x-form.input name="invoice_number" :label="__('InvoiceNumber')" wrap="col-6 col-md-2" maxlength="100" />
            <x-form.input name="invoice_date" :label="__('InvoiceDate')" :value="today()" type="date" wrap="col-6 col-md-2" />
            <x-form.file name="attachment" :label="__('InvoiceAttachment')" wrap="col-md-4" accept="image/*,.pdf" />
        </div>

        <h5>{{ __('Items') }}</h5>
        @foreach ($rows as $i => $row)
            <div class="card card-body mb-2">
                <input type="hidden" name="items[{{ $i }}][spare_part_id]" value="{{ $row['spare_part_id'] ?? '' }}">
                <div class="row g-2">
                    <x-form.input name="items[{{ $i }}][part_name]" :label="__('PartName')" label-class="small mb-0" :value="$row['part_name'] ?? ''" wrap="col-12 col-md-3" :readonly="filled($row['spare_part_id'] ?? null)" />
                    <x-form.input name="items[{{ $i }}][part_number]" :label="__('PartNumber')" label-class="small mb-0" :value="$row['part_number'] ?? ''" wrap="col-6 col-md-2" />
                    <x-form.input name="items[{{ $i }}][manufacturer]" :label="__('Manufacturer')" label-class="small mb-0" :value="$row['manufacturer'] ?? ''" wrap="col-6 col-md-2" />
                    <x-form.input name="items[{{ $i }}][quantity]" :label="__('ReceivedQty')" label-class="small mb-0" :value="$row['quantity'] ?? ''" wrap="col-4 col-md-1" type="number" min="0" />
                    <x-form.input name="items[{{ $i }}][unit]" :label="__('Unit')" label-class="small mb-0" :value="$row['unit'] ?? ''" wrap="col-4 col-md-1" />
                    <x-form.input name="items[{{ $i }}][unit_price]" :label="__('UnitPrice')" label-class="small mb-0" :value="$row['unit_price'] ?? ''" wrap="col-4 col-md-1" type="number" step="0.01" min="0" inputmode="decimal" />
                    <x-form.input name="items[{{ $i }}][notes]" :label="__('Notes')" label-class="small mb-0" :value="$row['notes'] ?? ''" wrap="col-12 col-md-2" />
                </div>
            </div>
        @endforeach

        <x-form.textarea name="notes" :label="__('Notes')" rows="2" />
        <button type="submit" class="btn btn-success btn-lg">{{ __('ConfirmReceipt') }}</button>
    </form>
</x-layouts.app>
