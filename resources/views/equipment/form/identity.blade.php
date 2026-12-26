<div class="row g-3">
    <x-form.input name="code" :label="__('Code')" :value="$equipment->code" wrap="col-md-4" :hint="$isEdit ? null : __('CodeHint')" placeholder="{{ $nextCode ?? '' }}" :required="$isEdit" maxlength="50" />
    <x-form.input name="name" :label="__('Name')" :value="$equipment->name" wrap="col-md-4" required maxlength="200" />
    <x-form.select name="category" :label="__('Category')" :value="$equipment->category" :options="\App\Enums\EquipmentCategory::cases()" wrap="col-md-4" />

    <x-form.select name="department_id" :label="__('Department')" :value="$equipment->department_id" :options="$departments" wrap="col-md-4" :placeholder="$equipment->department_id ? null : '—'" required />
    <x-form.input name="location" :label="__('Location')" :value="$equipment->location" wrap="col-md-4" maxlength="200" />
    <x-form.select name="status" :label="__('Status')" :value="$equipment->status" :options="\App\Enums\EquipmentStatus::cases()" wrap="col-md-4" />

    <x-form.input name="manufacturer" :label="__('Manufacturer')" :value="$equipment->manufacturer" wrap="col-md-4" maxlength="100" />
    <x-form.input name="model" :label="__('Model')" :value="$equipment->model" wrap="col-md-4" maxlength="100" />
    <x-form.input name="serial_number" :label="__('SerialNumber')" :value="$equipment->serial_number" wrap="col-md-4" maxlength="100" />

    <x-form.input name="purchase_date" :label="__('PurchaseDate')" :value="$equipment->purchase_date" wrap="col-md-4" type="date" />
    <x-form.input name="vendor" :label="__('Vendor')" :value="$equipment->vendor" wrap="col-md-4" maxlength="200" />
    <x-form.input name="purchase_price" :label="__('PurchasePrice')" :value="$equipment->purchase_price" wrap="col-md-4" type="number" step="0.01" min="0" />
</div>
