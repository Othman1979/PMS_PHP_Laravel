<x-layouts.app :title="__('NewMaintenanceRequest')">
    <h2>{{ __('NewMaintenanceRequest') }}</h2>
    <div class="row">
        <div class="col-lg-6">
            <form method="post" action="{{ route('requests.store') }}" enctype="multipart/form-data">
                @csrf
                <x-form.select name="department_id" :label="__('Department')" :value="$defaultDepartment" :options="$departments" required />
                <x-form.select name="equipment_id" :label="__('Equipment').' '.__('Optional')">
                    @include('requests.partials.equipment-options')
                </x-form.select>
                <x-form.check name="food_safety_impact" :label="__('FoodSafetyImpactQuestion')" label-class="fw-semibold" :hint="__('FoodSafetyImpactHint')" />
                <x-form.input name="location" :label="__('FaultLocation').' — '.__('GeneralFault')" maxlength="255" placeholder="{{ __('FaultLocationHint') }}" />
                <x-form.textarea name="description" :label="__('Description')" rows="4" required maxlength="2000" />
                <x-form.select name="priority_id" :label="__('Priority')" :value="$defaultPriority->id" :options="$priorities" :text="fn ($p) => $p->label()" />
                @if ($faultTypes->isNotEmpty())
                    <x-form.select name="fault_type_id" :label="__('FaultType').' '.__('Optional')" :options="$faultTypes" placeholder="—" />
                @endif
                <x-form.file name="files[]" id="files" :label="__('AttachFiles').' '.__('Optional')" multiple accept="image/*,.pdf" />
                <x-form.actions :cancel="route('requests.index')" :label="__('Submit')" />
            </form>
        </div>
    </div>

    <x-slot:scripts>
        <x-script src="js/pages/request-equipment.js" />
    </x-slot:scripts>
</x-layouts.app>
