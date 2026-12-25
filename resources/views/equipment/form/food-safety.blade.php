<h5 class="mt-4">{{ __('FoodSafetySection') }} <small class="text-muted fw-normal">HACCP / FSSC 22000</small></h5>
<div class="row g-3" id="foodSafetyFields" data-commissioned="{{ $equipment->commissioned_at !== null ? 1 : 0 }}">
    <div class="col-md-3">
        <x-form.check name="food_contact" :label="__('FoodContact')" :checked="$equipment->food_contact" wrap="" data-fs-flag />
        <div class="form-text">{{ __('FoodContactHint') }}</div>
    </div>
    <div class="col-md-3">
        <x-form.check name="is_critical" :label="__('CriticalEquipment')" :checked="$equipment->is_critical" wrap="" data-fs-flag />
        <div class="form-text">{{ __('CriticalEquipmentHint') }}</div>
    </div>
    <x-form.input name="ccp_reference" :label="__('CcpReference')" :value="$equipment->ccp_reference" wrap="col-md-3" maxlength="100" placeholder="CCP-1 / oPRP-2" data-fs-flag />
    <div class="col-md-3">
        <x-form.check name="hygienic_design" :label="__('HygienicDesign')" :checked="$equipment->hygienic_design" wrap="" />
        <div class="form-text">{{ __('HygienicDesignHint') }}</div>
    </div>
    <div class="col-12">
        <div class="alert alert-warning small mb-0 d-none" id="commissioningHint">{{ __('CommissioningHint') }}</div>
    </div>
    <x-form.file name="purchase_spec" :label="__('PurchaseSpec')" :current="$equipment->purchase_spec_url" wrap="col-md-6" />
    <x-form.file name="conformity_doc" :label="__('ConformityDoc')" :current="$equipment->conformity_doc_url" wrap="col-md-6" />
</div>
