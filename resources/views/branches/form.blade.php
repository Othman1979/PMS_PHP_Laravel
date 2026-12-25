@php $isEdit = $branch->exists; @endphp
<x-layouts.app :title="$isEdit ? __('EditBranch') : __('AddBranch')">
    <h2>{{ $isEdit ? __('EditBranch') : __('AddBranch') }}</h2>
    <div class="row">
        <div class="col-lg-5">
            <form method="post" action="{{ $isEdit ? route('branches.update', $branch) : route('branches.store') }}">
                @csrf
                @if ($isEdit) @method('put') @endif
                <x-form.input name="name_en" :label="__('BranchNameEn')" :value="$branch->name_en" dir="ltr" required maxlength="100" />
                <x-form.input name="name_ar" :label="__('BranchNameAr')" :value="$branch->name_ar" dir="rtl" required maxlength="100" />
                <x-form.check name="is_active" :label="__('Active')" :checked="$branch->is_active" />
                <x-form.actions :cancel="route('branches.index')" />
            </form>
        </div>
    </div>
</x-layouts.app>
