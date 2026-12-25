@php $isEdit = $equipment->exists; @endphp
<x-layouts.app :title="$isEdit ? __('EditEquipment') : __('AddEquipment')" dialog-size="lg">
    <h2>{{ $isEdit ? __('EditEquipment') : __('AddEquipment') }}</h2>

    <form method="post" enctype="multipart/form-data" action="{{ $isEdit ? route('equipment.update', $equipment) : route('equipment.store') }}">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        @include('equipment.form.identity')
        @include('equipment.form.warranty')
        @include('equipment.form.food-safety')
        @include('equipment.form.calibration')

        <h5 class="mt-4">{{ __('Attachments') }}</h5>
        <div class="row g-3">
            <x-form.file name="photo" :label="__('EquipmentPhoto')" :current="$equipment->photo_url" wrap="col-md-6" accept="image/*" />
            <x-form.file name="manual" :label="__('Manual')" :current="$equipment->manual_file_url" wrap="col-md-6" />
            <x-form.textarea name="notes" :label="__('Notes')" :value="$equipment->notes" wrap="col-12" rows="2" />
        </div>

        <div class="mt-4">
            <x-form.actions :cancel="$isEdit ? route('equipment.show', $equipment) : route('equipment.index')" />
        </div>
    </form>

    <x-slot:scripts>
        <x-script src="js/pages/equipment-form.js" />
    </x-slot:scripts>
</x-layouts.app>
