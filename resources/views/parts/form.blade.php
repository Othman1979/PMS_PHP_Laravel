@php $isEdit = $part->exists; @endphp
<x-layouts.app :title="$isEdit ? __('EditSparePart') : __('AddSparePart')">
    <h2>{{ $isEdit ? __('EditSparePart') : __('AddSparePart') }}</h2>
    <div class="row">
        <div class="col-lg-5">
            <form method="post" action="{{ $isEdit ? route('parts.update', $part) : route('parts.store') }}" enctype="multipart/form-data">
                @csrf
                @if ($isEdit) @method('PUT') @endif
                <x-form.input name="name" :label="__('Name')" :value="$part->name" required maxlength="200" />
                <div class="row g-2 mb-3">
                    <x-form.input name="part_number" :label="__('PartNumber')" :value="$part->part_number" wrap="col-sm-4" :hint="$isEdit ? null : __('NumberHint')" placeholder="{{ $nextNumber ?? '' }}" maxlength="100" />
                    <x-form.input name="manufacturer" :label="__('Manufacturer')" :value="$part->manufacturer" wrap="col-sm-5" maxlength="200" />
                    <x-form.input name="unit" :label="__('Unit')" :value="$part->unit" wrap="col-sm-3" placeholder="{{ __('UnitPlaceholder') }}" maxlength="30" />
                </div>
                @if ($isEdit)<input type="hidden" name="quantity_shown" value="{{ old('quantity_shown', $part->quantity) }}">@endif
                <x-form.input name="quantity" :label="__('Quantity')" :value="$part->quantity" type="number" min="0" required />
                <x-form.input name="minimum_quantity" :label="__('MinimumQuantity')" :value="$part->minimum_quantity" type="number" min="0" required />
                <x-form.input name="unit_cost" :label="__('UnitCost')" :value="$part->unit_cost" type="number" step="0.01" min="0" required />
                <div class="border rounded p-3 mb-3 bg-light">
                    <x-form.check name="is_food_grade" :label="__('FoodGrade')" label-class="fw-semibold" :checked="$part->is_food_grade" wrap="mb-2" :hint="__('FoodGradeHint')" />
                    <x-form.file name="food_grade_certificate" :label="__('FoodGradeCertificate')" :current="$part->food_grade_certificate_url" :current-label="__('ViewDocument')" :wrap="false" accept=".pdf,image/*" />
                </div>
                <x-form.actions :cancel="route('parts.index')" />
            </form>
        </div>
    </div>
</x-layouts.app>
