@php
    use App\Enums\Permission as P;
    $canOrder = auth()->user()->can(P::PmManage);
    $canManage = auth()->user()->can(P::PartsManage);
    $canDelete = auth()->user()->can(P::PartsDelete);
    $adjustLink = \App\Support\RowLinks::to('parts.adjust');
    $editLink = \App\Support\RowLinks::to('parts.edit');
    $destroyLink = \App\Support\RowLinks::to('parts.destroy');
    $historyLink = \App\Support\RowLinks::to('parts.movements', 'spare_part_id');
@endphp
<x-layouts.app :title="__('SpareParts')">
    <x-page-header :title="__('SpareParts')" class="flex-wrap gap-2">
        @if ($canOrder || $canManage)
            <div class="d-flex flex-wrap gap-2">
                @if ($canOrder)
                    <a class="btn btn-outline-primary" href="{{ route('purchases.create') }}">+ {{ __('NewPurchaseRequest') }}</a>
                    <a class="btn btn-outline-secondary" href="{{ route('parts.movements') }}">{{ __('StockMovements') }}</a>
                @endif
                @if ($canManage)
                    <a class="btn btn-primary" href="{{ route('parts.create') }}">+ {{ __('AddSparePart') }}</a>
                @endif
            </div>
        @endif
    </x-page-header>

    <x-search :value="$q" />
    <form id="adjustForm" method="post" data-repeat>@csrf</form>
    <form id="deleteForm" method="post" onsubmit="return confirm(@js(__('AreYouSure')))">@csrf @method('DELETE')</form>
    <div class="table-responsive" data-live-list="spare_parts">
        <table class="table table-hover align-middle">
            <thead>
                <tr><th>{{ __('Name') }}</th><th>{{ __('PartNumber') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('MinimumQuantity') }}</th><th>{{ __('UnitCost') }}</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($parts as $p)
                    <tr @class(['table-warning' => $p->isLow()])>
                        <td>
                            {{ $p->name }} <span class="small text-muted">{{ $p->manufacturer }}</span>
                            @if ($p->is_food_grade)
                                <span class="badge bg-success-subtle text-success-emphasis border border-success" title="{{ __('FoodGradeHint') }}">{{ __('FoodGrade') }}</span>
                                @if ($p->food_grade_certificate_url)<a href="{{ $p->food_grade_certificate_url }}" target="_blank" class="small">📄</a>@endif
                            @endif
                        </td>
                        <td>{{ $p->part_number }}</td>
                        <td>
                            {{ $p->quantity }} {{ $p->unit }}
                            @if ($p->isLow())
                                <span class="badge bg-danger">{{ __('LowStock') }}</span>
                            @endif
                            @if ($canManage)
                                <span class="ms-2">
                                    <button form="adjustForm" formaction="{{ $adjust = $adjustLink($p->id) }}" name="delta" value="1" class="btn btn-sm btn-outline-secondary">+1</button>
                                    <button form="adjustForm" formaction="{{ $adjust }}" name="delta" value="-1" class="btn btn-sm btn-outline-secondary">-1</button>
                                </span>
                            @endif
                        </td>
                        <td>{{ $p->minimum_quantity }}</td>
                        <td>{{ number_format($p->unit_cost, 2) }}</td>
                        <td class="text-nowrap">
                            @if ($canOrder)
                                <a class="btn btn-sm btn-outline-info" href="{{ $historyLink($p->id) }}">{{ __('PartHistory') }}</a>
                            @endif
                            @if ($canManage)
                                <a class="btn btn-sm btn-outline-secondary" href="{{ $editLink($p->id) }}">{{ __('Edit') }}</a>
                            @endif
                            @if ($canDelete)
                                <button form="deleteForm" formaction="{{ $destroyLink($p->id) }}" class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="6" />
                @endforelse
            </tbody>
        </table>
    </div>
    <x-more-rows :rows="$parts" />

    <x-slot:scripts>
        <x-script src="js/pages/long-list.js" />
    </x-slot:scripts>
</x-layouts.app>
