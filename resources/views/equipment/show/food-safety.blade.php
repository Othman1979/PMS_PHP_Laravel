@php use App\Enums\Permission as P; @endphp
<x-card :title="__('FoodSafetySection')" class="mb-3 {{ $equipment->requiresCommissioning() ? 'border-warning' : '' }}">
    <table class="table mb-0">
        <tr><th style="width:45%">{{ __('FoodContact') }}</th><td>{{ $equipment->food_contact ? __('Yes') : __('No') }}</td></tr>
        <tr><th>{{ __('CriticalEquipment') }}</th><td>{{ $equipment->is_critical ? __('Yes') : __('No') }}</td></tr>
        <tr><th>{{ __('CcpReference') }}</th><td>{{ $equipment->ccp_reference ?: '-' }}</td></tr>
        <tr><th>{{ __('HygienicDesign') }}</th><td>{{ $equipment->hygienic_design ? __('Yes') : __('No') }}</td></tr>
        <tr><th>{{ __('PurchaseSpec') }}</th><td><x-file-link :url="$equipment->purchase_spec_url" /></td></tr>
        <tr><th>{{ __('ConformityDoc') }}</th><td><x-file-link :url="$equipment->conformity_doc_url" /></td></tr>
        <tr>
            <th>{{ __('Commissioning') }}</th>
            <td>
                @if ($equipment->commissioned_at)
                    <span class="badge bg-success">{{ __('Commissioned') }}</span>
                    <div class="small text-muted">{{ $equipment->commissioned_at->format('Y-m-d H:i') }} — {{ $equipment->commissionedBy?->full_name ?? '-' }}</div>
                    @if ($equipment->commissioning_notes)<div class="small" style="white-space:pre-line">{{ $equipment->commissioning_notes }}</div>@endif
                @elseif ($equipment->isFoodSafetyRelevant())
                    <span class="badge bg-warning text-dark">{{ __('AwaitingCommissioning') }}</span>
                @else
                    <span class="text-muted">{{ __('NotRequired') }}</span>
                @endif
            </td>
        </tr>
    </table>
    @if ($equipment->requiresCommissioning() && auth()->user()->can(P::EquipmentCommission))
        <div class="card-body border-top">
            <form action="{{ route('equipment.commission', $equipment) }}" method="post">
                @csrf
                @unless ($equipment->hasCommissioningDocuments())
                    <div class="alert alert-warning small">{{ __('Error_CommissioningDocs') }}</div>
                @endunless
                <x-form.textarea name="commissioning_notes" :label="__('TrialRunNotes')" :wrap="false" class="mb-2" required maxlength="2000" placeholder="{{ __('TrialRunPlaceholder') }}" />
                <button class="btn btn-success w-100" @disabled(! $equipment->hasCommissioningDocuments())>{{ __('ApproveCommissioning') }}</button>
            </form>
        </div>
    @endif
</x-card>
