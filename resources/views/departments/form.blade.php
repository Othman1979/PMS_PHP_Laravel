@php $isEdit = $department->exists; @endphp
<x-layouts.app :title="$isEdit ? __('EditDepartment') : __('AddDepartment')">
    <h2>{{ $isEdit ? __('EditDepartment') : __('AddDepartment') }}</h2>
    <div class="row">
        <div class="col-lg-5">
            <form method="post" action="{{ $isEdit ? route('departments.update', $department) : route('departments.store') }}">
                @csrf
                @if ($isEdit) @method('put') @endif
                <x-form.select name="branch_id" :label="__('Branch')" :value="$department->branch_id" :options="$branches" required />
                <x-form.input name="name_en" :label="__('DepartmentNameEn')" :value="$department->name_en" dir="ltr" required maxlength="100" />
                <x-form.input name="name_ar" :label="__('DepartmentNameAr')" :value="$department->name_ar" dir="rtl" required maxlength="100" />
                <x-form.check name="is_active" :label="__('Active')" :checked="$department->is_active" />
                <x-form.actions :cancel="route('departments.index')" />
            </form>
        </div>
    </div>
</x-layouts.app>
