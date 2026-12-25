@php $isEdit = $user->exists; @endphp
<x-layouts.app :title="$isEdit ? __('EditUser') : __('AddUser')">
    <h2>{{ $isEdit ? __('EditUser') : __('AddUser') }}</h2>
    <div class="row">
        <div class="col-lg-5">
            <form method="post" action="{{ $isEdit ? route('users.update', $user) : route('users.store') }}">
                @csrf
                @if ($isEdit) @method('put') @endif
                <x-form.input name="full_name" :label="__('FullName')" :value="$user->full_name" required maxlength="150" />
                <x-form.input name="username" :label="__('UserName')" :value="$user->username" required autocomplete="off" autocapitalize="none" dir="ltr" />
                <x-form.input name="phone" :label="__('Phone')" :value="$user->phone" dir="ltr" />
                <x-form.select name="department_id" :label="__('Department')" :value="$user->department_id" :options="$departments" :placeholder="__('None')" />
                <x-form.select name="role" :label="__('Role')" :value="$user->role" :options="\App\Enums\Role::cases()" />
                <div class="mb-3">
                    <label class="form-label d-block">{{ __('UserGroups') }}</label>
                    <div class="form-text mb-2">{{ __('UserGroupsHint') }}</div>
                    <input type="hidden" name="groups">
                    @foreach ($groups as $g)
                        <x-form.check name="groups[]" id="group_{{ $g->id }}" :value="$g->id" :checked="in_array($g->id, array_map('intval', $selectedGroups ?? []), true)" :switch="false" wrap="">{{ $g->localized_name }} <small class="text-muted">({{ $g->permissions->count() }} {{ __('Permissions') }})</small></x-form.check>
                    @endforeach
                </div>
                <x-form.select name="trade" :label="__('TechnicianTrade')" :value="$user->trade" :options="\App\Enums\TechnicianTrade::cases()" :placeholder="__('None')" />
                <x-form.select name="specialty" :value="$user->specialty" :options="\App\Enums\EquipmentCategory::cases()" :placeholder="__('None')">
                    <x-slot:label>{{ __('Specialty') }} <small class="text-muted">({{ \App\Enums\Role::Technician->label() }})</small></x-slot:label>
                </x-form.select>
                <x-form.input name="password" :label="$isEdit ? __('NewPassword') : __('Password')" :hint="$isEdit ? __('NewPasswordHint') : null" type="password" autocomplete="new-password" :required="! $isEdit" minlength="4" />
                <x-form.check name="is_active" :label="__('Active')" :checked="$user->is_active" />
                <x-form.actions :cancel="route('users.index')" />
            </form>
        </div>
    </div>
</x-layouts.app>
