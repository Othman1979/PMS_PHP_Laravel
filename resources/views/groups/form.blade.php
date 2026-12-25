@php $isEdit = $group->exists; @endphp
<x-layouts.app :title="$isEdit ? __('EditGroup') : __('AddGroup')">
    <h2>{{ $isEdit ? __('EditGroup') : __('AddGroup') }}</h2>
    <form method="post" action="{{ $isEdit ? route('groups.update', $group) : route('groups.store') }}">
        @csrf
        @if ($isEdit) @method('put') @endif
        <div class="row">
            <div class="col-lg-4">
                <x-form.input name="name_ar" :label="__('GroupNameAr')" :value="$group->name_ar" required maxlength="100" />
                <x-form.input name="name_en" :label="__('GroupNameEn')" :value="$group->name_en" required maxlength="100" dir="ltr" />
                <x-form.textarea name="description" :label="__('Description')" :value="$group->description" maxlength="500" />
                @if ($group->default_for_role)
                    <div class="alert alert-light border small">{{ __('DefaultGroupHint', ['role' => $group->default_for_role->label()]) }}</div>
                @endif
            </div>
            <div class="col-lg-8">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label mb-0">{{ __('Permissions') }}</label>
                    <div>
                        <button type="button" class="btn btn-sm btn-link" data-perm-all="1">{{ __('SelectAll') }}</button>
                        <button type="button" class="btn btn-sm btn-link" data-perm-all="0">{{ __('ClearAll') }}</button>
                    </div>
                </div>
                <input type="hidden" name="permissions">
                <div class="row g-3" id="permissionMatrix">
                    @foreach ($modules as $module => $permissions)
                        <div class="col-md-6">
                            <x-card :title="__('Module_'.$module)" class="h-100" header-class="py-2">
                                <div class="card-body py-2">
                                    @foreach ($permissions as $permission)
                                        <x-form.check name="permissions[]" id="perm_{{ str_replace('.', '_', $permission->value) }}" :value="$permission->value" :label="$permission->label()" :checked="in_array($permission->value, $selected ?? [], true)" :switch="false" wrap="" />
                                    @endforeach
                                </div>
                            </x-card>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="mt-3">
            <x-form.actions :cancel="route('groups.index')" />
        </div>
    </form>
    <x-slot:scripts>
        <script>
            document.querySelectorAll('[data-perm-all]').forEach(btn => btn.addEventListener('click', () => {
                document.querySelectorAll('#permissionMatrix input').forEach(box => { box.checked = btn.dataset.permAll === '1'; });
            }));
        </script>
    </x-slot:scripts>
</x-layouts.app>
