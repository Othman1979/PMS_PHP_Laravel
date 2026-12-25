<x-layouts.app :title="__('ManageBranches')">
    <x-page-header :title="__('ManageBranches')">
        <a class="btn btn-primary" href="{{ route('branches.create') }}">+ {{ __('AddBranch') }}</a>
    </x-page-header>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>{{ __('BranchNameEn') }}</th><th>{{ __('BranchNameAr') }}</th><th>{{ __('Departments') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($branches as $b)
                    <tr>
                        <td dir="ltr">{{ $b->name_en }}</td>
                        <td dir="rtl">{{ $b->name_ar }}</td>
                        <td>{{ $b->departments_count }}</td>
                        <td><x-active-badge :active="$b->is_active" /></td>
                        <td class="text-nowrap">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('branches.edit', $b) }}">{{ __('Edit') }}</a>
                            <x-delete-button :action="route('branches.destroy', $b)" />
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.app>
