<x-layouts.app :title="__('ManageDepartments')">
    <x-page-header :title="__('ManageDepartments')">
        <a class="btn btn-primary" href="{{ route('departments.create') }}">+ {{ __('AddDepartment') }}</a>
    </x-page-header>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr>@if ($multiBranch)<th>{{ __('Branch') }}</th>@endif<th>{{ __('DepartmentNameEn') }}</th><th>{{ __('DepartmentNameAr') }}</th><th>{{ __('Users') }}</th><th>{{ __('Equipment') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($departments as $d)
                    <tr>
                        @if ($multiBranch)<td>{{ $d->branch?->localized_name }}</td>@endif
                        <td dir="ltr">{{ $d->name_en }}</td>
                        <td dir="rtl">{{ $d->name_ar }}</td>
                        <td>{{ $d->users_count }}</td>
                        <td>{{ $d->equipment_count }}</td>
                        <td><x-active-badge :active="$d->is_active" /></td>
                        <td class="text-nowrap">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('departments.edit', $d) }}">{{ __('Edit') }}</a>
                            <x-delete-button :action="route('departments.destroy', $d)" />
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.app>
