<x-layouts.app :title="__('ManageBranches')">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">{{ __('ManageBranches') }}</h2>
        <a class="btn btn-primary" href="{{ route('branches.create') }}">+ {{ __('AddBranch') }}</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>{{ __('BranchNameEn') }}</th><th>{{ __('BranchNameAr') }}</th><th>{{ __('Departments') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($branches as $b)
                    <tr>
                        <td dir="ltr">{{ $b->name_en }}</td>
                        <td dir="rtl">{{ $b->name_ar }}</td>
                        <td>{{ $b->departments_count }}</td>
                        <td><span class="badge {{ $b->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $b->is_active ? __('Active') : __('Inactive') }}</span></td>
                        <td class="text-nowrap">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('branches.edit', $b) }}">{{ __('Edit') }}</a>
                            <form action="{{ route('branches.destroy', $b) }}" method="post" class="d-inline" onsubmit="return confirm(@js(__('AreYouSure')))">
                                @csrf @method('delete')
                                <button class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.app>
