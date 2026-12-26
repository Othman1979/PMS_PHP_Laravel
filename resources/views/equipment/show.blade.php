@php
    use App\Enums\CalibrationStatus;
    use App\Enums\Permission as P;
    $calibration = $equipment->calibrationStatus();
    $date = fn ($value) => $value?->format('Y-m-d');
@endphp
<x-layouts.app :title="__('EquipmentDetails')">
    <x-page-header class="flex-wrap gap-2" data-live-list="equipment" data-live-self="{{ $equipment->id }}">
        <x-slot:title>{{ $equipment->name }} <small class="text-muted">{{ $equipment->code }}</small></x-slot:title>
        <div>
            <a class="btn btn-primary" href="{{ route('requests.create', ['equipment_id' => $equipment->id]) }}">+ {{ __('NewRequest') }}</a>
            @can(P::EquipmentManage)
                <a class="btn btn-outline-secondary" href="{{ route('equipment.edit', $equipment) }}">{{ __('Edit') }}</a>
            @endcan
        </div>
    </x-page-header>

    @if ($equipment->requiresCommissioning())
        <div class="alert alert-warning"><strong>{{ __('AwaitingCommissioning') }}:</strong> {{ __('CommissioningHint') }}</div>
    @endif
    @if ($calibration === CalibrationStatus::Expired)
        <div class="alert alert-danger"><strong>{{ __('Calibration_Expired') }}:</strong> {{ str_replace('{0}', $date($equipment->next_calibration_date), __('CalibrationExpiredNotice')) }}</div>
    @elseif ($calibration === CalibrationStatus::DueSoon)
        <div class="alert alert-warning">{{ str_replace('{0}', $date($equipment->next_calibration_date), __('CalibrationDueSoonNotice')) }}</div>
    @endif

    @if ($equipment->isUnderWarranty())
        <div class="alert alert-success">
            {{ str_replace('{0}', $date($equipment->warranty_end), __('AutoWarrantyNotice')) }}
            @if ($equipment->warranty_provider)<span>({{ $equipment->warranty_provider }})</span>@endif
        </div>
    @elseif ($equipment->warranty_end)
        <div class="alert alert-secondary">{{ __('WarrantyExpired') }}: {{ $date($equipment->warranty_end) }}</div>
    @endif

    <div class="row g-4">
        <div class="col-md-6">
            @include('equipment.show.info')
            @if ($equipment->notes)
                <x-card :title="__('Notes')" class="mt-3">
                    <div class="card-body" style="white-space:pre-line">{{ $equipment->notes }}</div>
                </x-card>
            @endif
        </div>

        <div class="col-md-6">
            @can(P::EquipmentManage)
                @include('equipment.show.qr-code')
            @endcan
            @include('equipment.show.warranty')
            @include('equipment.show.food-safety')
            @if ($equipment->is_measuring_device || auth()->user()->can(P::EquipmentCalibrate))
                @include('equipment.show.calibration')
            @endif
            @if ($equipment->pmPlans->isNotEmpty())
                <x-card :title="__('PMPlans')" class="mb-3">
                    <ul class="list-group list-group-flush">
                        @foreach ($equipment->pmPlans as $p)
                            <li class="list-group-item d-flex justify-content-between">
                                <span>{{ $p->localized_task }} ({{ $p->strategy->label() }})</span>
                                <span class="badge {{ $p->isOverdue() ? 'bg-danger' : 'bg-info text-dark' }}">{{ $date($p->next_due_date) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    </div>

    @include('equipment.show.history')

    @can(P::EquipmentDelete)
        <x-delete-button :action="route('equipment.destroy', $equipment)" form-class="mt-3" />
    @endcan
</x-layouts.app>
