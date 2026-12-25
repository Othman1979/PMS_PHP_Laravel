@php
    use App\Enums\CalibrationStatus;
    use App\Enums\Permission as P;
@endphp
<div @class(['card mb-3', 'border-danger' => $calibration === CalibrationStatus::Expired])>
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>{{ __('Calibration') }}</strong>
        {{ $calibration->toBadge() }}
    </div>
    @if ($equipment->is_measuring_device)
        <table class="table mb-0">
            <tr><th style="width:45%">{{ __('CalibrationIntervalDays') }}</th><td>{{ $equipment->calibration_interval_days ?? '-' }}</td></tr>
            <tr><th>{{ __('LastCalibration') }}</th><td>{{ $date($equipment->last_calibration_date) ?? '-' }}</td></tr>
            <tr><th>{{ __('NextCalibration') }}</th><td @class(['fw-semibold text-danger' => $calibration->needsAttention()])>{{ $date($equipment->next_calibration_date) ?? '-' }}</td></tr>
            <tr><th>{{ __('CalibrationProvider') }}</th><td>{{ $equipment->calibration_provider ?? '-' }}</td></tr>
            @if ($equipment->calibration_certificate_url)
                <tr><th>{{ __('CalibrationCertificate') }}</th><td><x-file-link :url="$equipment->calibration_certificate_url" /></td></tr>
            @endif
        </table>
    @endif
    @if ($equipment->calibrations->isNotEmpty())
        <div class="table-responsive border-top">
            <table class="table table-sm mb-0">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Result') }}</th><th>{{ __('NextCalibration') }}</th><th>{{ __('CalibrationProvider') }}</th><th>{{ __('Certificate') }}</th><th>{{ __('User') }}</th></tr></thead>
                <tbody>
                    @foreach ($equipment->calibrations as $c)
                        <tr>
                            <td>{{ $date($c->calibrated_at) }}</td>
                            <td>{{ $c->result->toBadge() }}</td>
                            <td>{{ $date($c->next_due_date) ?? '-' }}</td>
                            <td>{{ $c->provider ?? '-' }}</td>
                            <td>@if ($c->certificate_url)<x-file-link :url="$c->certificate_url" :label="$c->certificate_number" />@else{{ $c->certificate_number ?? '-' }}@endif</td>
                            <td class="small text-muted">{{ $c->recordedBy?->full_name ?? '-' }}@if ($c->notes)<div>{{ $c->notes }}</div>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @can(P::EquipmentCalibrate)
        <div class="card-body border-top">
            <details {{ $errors->hasAny(['calibrated_at', 'next_due_date', 'result', 'provider', 'certificate_number', 'certificate', 'notes']) ? 'open' : '' }}>
                <summary class="fw-semibold mb-2" style="cursor:pointer">{{ __('RecordCalibration') }}</summary>
                <form action="{{ route('equipment.calibrate', $equipment) }}" method="post" enctype="multipart/form-data" class="row g-2">
                    @csrf
                    <x-form.input name="calibrated_at" :label="__('CalibrationDate')" label-class="small" :value="today()" type="date" max="{{ today()->toDateString() }}" class="form-control-sm" wrap="col-6" required />
                    <x-form.input name="next_due_date" :label="__('NextCalibration')" label-class="small" :hint="__('NextCalibrationHint')" type="date" class="form-control-sm" wrap="col-6" />
                    <x-form.select name="result" :label="__('Result')" label-class="small" :options="\App\Enums\CalibrationResult::cases()" class="form-select-sm" wrap="col-6" />
                    <x-form.input name="provider" :label="__('CalibrationProvider')" label-class="small" :value="$equipment->calibration_provider" class="form-control-sm" wrap="col-6" maxlength="200" />
                    <x-form.input name="certificate_number" :label="__('CertificateNumber')" label-class="small" class="form-control-sm" wrap="col-6" maxlength="100" />
                    <x-form.file name="certificate" :label="__('CalibrationCertificate')" label-class="small" class="form-control-sm" wrap="col-6" />
                    <div class="col-12"><input name="notes" value="{{ old('notes') }}" class="form-control form-control-sm" maxlength="1000" placeholder="{{ __('Notes') }}"></div>
                    <div class="col-12"><button class="btn btn-primary btn-sm w-100">{{ __('RecordCalibration') }}</button></div>
                </form>
            </details>
        </div>
    @endcan
</div>
