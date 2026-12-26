<x-layouts.app :title="__('PurchaseRequests')">
    <x-page-header :title="__('PurchaseRequests')" class="flex-wrap gap-2">
        <a class="btn btn-primary" href="{{ route('purchases.create') }}">+ {{ __('NewPurchaseRequest') }}</a>
    </x-page-header>

    <form method="get" class="row g-2 mb-3">
        <div class="col-auto">
            <select name="status" class="form-select" onchange="this.form.submit()">
                <x-form.options :options="\App\Enums\PurchaseRequestStatus::cases()" :value="$status" :placeholder="__('Status')" />
            </select>
        </div>
    </form>

    <div class="table-responsive" data-live-list="purchase_requests">
        <table class="table table-hover align-middle">
            <thead>
                <tr><th>{{ __('RequestNumber') }}</th><th>{{ __('Date') }}</th><th>{{ __('CreatedBy') }}</th><th>{{ __('Items') }}</th><th>{{ __('EstimatedTotal') }}</th><th>{{ __('Status') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($purchases as $p)
                    <tr>
                        <td><a href="{{ route('purchases.show', $p) }}">{{ $p->number }}</a></td>
                        <td class="text-nowrap">{{ $p->created_at->format('Y-m-d') }}</td>
                        <td>{{ $p->createdBy?->full_name }}</td>
                        <td class="small">{{ $p->items->map(fn ($i) => $i->part_name.' × '.$i->quantity)->implode(__('ListSeparator')) }}</td>
                        <td>{{ number_format($p->estimatedTotal(), 2) }}</td>
                        <td>{{ $p->status->toBadge() }}</td>
                    </tr>
                @empty
                    <x-empty-row cols="6" />
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $purchases->links() }}

    <x-slot:scripts>
        <x-script src="js/pages/long-list.js" />
    </x-slot:scripts>
</x-layouts.app>
