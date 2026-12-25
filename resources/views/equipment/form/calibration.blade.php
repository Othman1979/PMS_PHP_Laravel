<h5 class="mt-4">{{ __('Calibration') }}</h5>
<x-form.check name="is_measuring_device" id="isMeasuring" :label="__('MeasuringDevice')" :checked="$equipment->is_measuring_device" wrap="mb-2" :hint="__('MeasuringDeviceHint')" />
<div id="calibrationFields" @class(['row g-3', 'd-none' => ! old('is_measuring_device', $equipment->is_measuring_device)])>
    <x-form.input name="calibration_interval_days" :label="__('CalibrationIntervalDays')" :value="$equipment->calibration_interval_days" wrap="col-md-3" type="number" min="1" max="3650" />
    <x-form.input name="last_calibration_date" :label="__('LastCalibration')" :value="$equipment->last_calibration_date" wrap="col-md-3" type="date" />
    <x-form.input name="next_calibration_date" :label="__('NextCalibration')" :value="$equipment->next_calibration_date" wrap="col-md-3" type="date" :hint="__('NextCalibrationHint')" />
    <x-form.input name="calibration_provider" :label="__('CalibrationProvider')" :value="$equipment->calibration_provider" wrap="col-md-3" maxlength="200" />
    <x-form.file name="calibration_certificate" :label="__('CalibrationCertificate')" :current="$equipment->calibration_certificate_url" wrap="col-md-6" />
</div>
