<x-layouts.app :title="__('NewPurchaseRequest')" dialog-size="lg">
    <h2>{{ __('NewPurchaseRequest') }}</h2>

    <form method="post" action="{{ route('purchases.store') }}">
        @csrf
        <p class="text-muted small mb-2">{{ __('PurchaseRequestHint') }}</p>
        <x-form.textarea name="reason" :label="__('Reason')" rows="2" placeholder="{{ __('ReasonPlaceholder') }}" />

        <h5>{{ __('Items') }}</h5>
        <datalist id="partNames">
            @foreach ($parts as $p)
                <option value="{{ $p->name }}"></option>
            @endforeach
        </datalist>
        <div id="items">
            @foreach (old('items', [['quantity' => 1]]) as $i => $row)
                <div class="card card-body mb-2 item-row">
                    <input type="hidden" name="items[{{ $i }}][spare_part_id]" value="{{ $row['spare_part_id'] ?? '' }}" class="part-id">
                    <div class="row g-2">
                        <x-form.input name="items[{{ $i }}][part_name]" :label="__('PartName')" label-class="small mb-0" :value="$row['part_name'] ?? ''" wrap="col-12 col-md-4" class="part-name" list="partNames" autocomplete="off" placeholder="{{ __('PartNameHint') }}" />
                        <x-form.input name="items[{{ $i }}][part_number]" :label="__('PartNumber')" label-class="small mb-0" :value="$row['part_number'] ?? ''" wrap="col-6 col-md-2" class="part-number" />
                        <x-form.input name="items[{{ $i }}][quantity]" :label="__('Quantity')" label-class="small mb-0" :value="$row['quantity'] ?? 1" wrap="col-3 col-md-1" class="part-qty" type="number" min="0" />
                        <x-form.input name="items[{{ $i }}][unit]" :label="__('Unit')" label-class="small mb-0" :value="$row['unit'] ?? ''" wrap="col-3 col-md-1" class="part-unit" />
                        <x-form.input name="items[{{ $i }}][estimated_unit_price]" :label="__('EstimatedUnitPrice')" label-class="small mb-0" :value="$row['estimated_unit_price'] ?? ''" wrap="col-6 col-md-2" class="part-price" type="number" step="0.01" min="0" inputmode="decimal" />
                        <x-form.input name="items[{{ $i }}][notes]" :label="__('Notes')" label-class="small mb-0" :value="$row['notes'] ?? ''" wrap="col-6 col-md-2" />
                        <div class="col-12 small text-muted part-stock"></div>
                    </div>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn btn-outline-secondary mb-3" id="addItem">+ {{ __('AddItem') }}</button>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-lg">{{ __('SubmitForApproval') }}</button>
            <a href="{{ route('purchases.index') }}" class="btn btn-outline-secondary btn-lg">{{ __('Cancel') }}</a>
        </div>
    </form>

    <x-slot:scripts>
        <x-script src="js/pages/purchase-form.js" :config="[
            'parts' => $parts->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'partNumber' => $p->part_number, 'unit' => $p->unit, 'unitCost' => (float) $p->unit_cost, 'quantity' => $p->quantity])->values(),
            'inStock' => __('InStock'),
            'priceMissing' => __('PriceMissingWarning'),
        ]" />
    </x-slot:scripts>
</x-layouts.app>
