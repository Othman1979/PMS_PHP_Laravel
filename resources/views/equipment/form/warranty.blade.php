@php $hasWarranty = (bool) old('has_warranty', $equipment->has_warranty); @endphp
<h5 class="mt-4">{{ __('WarrantyInfo') }}</h5>
<x-form.check name="has_warranty" id="hasWarranty" :label="__('HasWarranty')" :checked="$equipment->has_warranty" wrap="fs-5 mb-2" role="switch" />
<div id="warrantyFields" @class(['row g-3', 'd-none' => ! $hasWarranty])>
    <x-form.input name="warranty_start" :label="__('WarrantyStart')" :value="$equipment->warranty_start" wrap="col-md-3" type="date" />
    <x-form.input name="warranty_end" :value="$equipment->warranty_end" wrap="col-md-3" type="date">
        <x-slot:label>{{ __('WarrantyEnd') }} <span class="text-danger">*</span></x-slot:label>
    </x-form.input>
    <x-form.input name="warranty_provider" :label="__('WarrantyProvider')" :value="$equipment->warranty_provider" wrap="col-md-3" maxlength="200" />
    <x-form.input name="warranty_number" :label="__('WarrantyNumber')" :value="$equipment->warranty_number" wrap="col-md-3" maxlength="100" />
    <x-form.file name="warranty_doc" :label="__('WarrantyDocument')" :current="$equipment->warranty_document_url" wrap="col-md-6" />
</div>
