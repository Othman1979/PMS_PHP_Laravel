@php
    use App\Enums\RequestStatus as S;
    $user = auth()->user();
    $bulk = $user->canManage();
    $channel = $user->canWatchAllRequests() ? 'staff' : 'department.'.$user->department_id;
    $tabBase = collect($filters)->except(['status', 'overdue', 'food_safety', 'archived', 'page'])->all();
    $countable = ! $archived && $createdBy === '' && $search === '';
@endphp
<x-layouts.app :title="__('Requests')">
    <x-page-header :$title data-live-reload="{{ $channel }}" data-live-self="*">
        <a class="btn btn-primary" href="{{ route('requests.create') }}">+ {{ __('NewRequest') }}</a>
    </x-page-header>

    <ul class="nav nav-pills status-tabs flex-nowrap overflow-auto mb-3" id="statusTabs">
        <li class="nav-item"><a @class(['nav-link', 'active' => $status === null && ! $overdue && ! $foodSafety && ! $archived]) href="{{ route('requests.index', $tabBase + ['all' => 1]) }}">{{ __('AllStatuses') }} <span class="badge rounded-pill text-bg-light" data-count="all">{{ $counts->sum() }}</span></a></li>
        @if ($foodSafetyCount > 0 || $foodSafety)
            <li class="nav-item"><a @class(['nav-link text-danger', 'active' => $foodSafety]) href="{{ route('requests.index', $tabBase + ['food_safety' => 1]) }}">🛡 {{ __('FoodSafetyImpact') }} <span class="badge rounded-pill text-bg-danger" data-count="food_safety">{{ $foodSafetyCount }}</span></a></li>
        @endif
        <li class="nav-item"><a @class(['nav-link text-danger', 'active' => $overdue]) href="{{ route('requests.index', $tabBase + ['overdue' => 1]) }}">⏰ {{ __('Overdue') }} <span class="badge rounded-pill text-bg-danger" data-count="overdue">{{ $overdueCount }}</span></a></li>
        @foreach ([S::New, S::UnderReview, S::Assigned, S::Accepted, S::InProgress, S::WaitingParts, S::Completed, S::Reopened, S::Closed, S::Cancelled] as $s)
            <li class="nav-item"><a @class(['nav-link', 'active' => $status === $s && ! $archived]) href="{{ route('requests.index', $tabBase + ['status' => $s->value]) }}">{{ $s->label() }} <span class="badge rounded-pill text-bg-light" data-count="{{ $s->value }}">{{ $counts[$s->value] ?? 0 }}</span></a></li>
        @endforeach
        @can(\App\Enums\Permission::RequestsArchiveView)
            <li class="nav-item"><a @class(['nav-link text-secondary', 'active' => $archived]) href="{{ route('requests.index', $tabBase + ['archived' => 1]) }}">🗄 {{ __('Archive') }} <span class="badge rounded-pill text-bg-light">{{ $archivedCount }}</span></a></li>
        @endcan
    </ul>
    @if ($archived)
        <div class="alert alert-light border small py-2">{{ __('ArchiveHint', ['days' => \App\Models\Setting::archiveDays()]) }}</div>
    @endif

    <form method="get" class="row g-2 mb-3 align-items-center">
        @foreach (['status' => $status?->value, 'overdue' => $overdue, 'food_safety' => $foodSafety, 'archived' => $archived] as $name => $value)
            @if ($value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endif
        @endforeach
        <div class="col-12 col-md-4 col-lg-3">
            <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('SearchRequestsPlaceholder') }}">
        </div>
        @if ($branches->isNotEmpty())
            <div class="col-6 col-md-auto">
                <select name="branch_id" class="form-select" aria-label="{{ __('Branch') }}"><x-form.options :options="$branches" :value="$branchId" :placeholder="__('AllBranches')" /></select>
            </div>
        @endif
        <div class="col-6 col-md-auto">
            <select name="department_id" class="form-select"><x-form.options :options="$departments" :value="$departmentId" :placeholder="__('Department')" /></select>
        </div>
        <div class="col-6 col-md-auto">
            <input type="text" name="user" value="{{ $createdBy }}" class="form-control" placeholder="{{ __('CreatedBy') }}">
        </div>
        <div class="col-auto">
            <button class="btn btn-outline-secondary">{{ __('Filter') }}</button>
            @if ($filters !== [])
                <a class="btn btn-link btn-sm" href="{{ route('requests.index', ['reset' => 1]) }}">{{ __('ResetFilters') }}</a>
            @endif
        </div>
    </form>

    @if ($bulk)
        @include('requests.partials.bulk-bar')
    @endif
    <div class="table-responsive">
        <table class="table table-hover align-middle table-cards">
            <thead>
                <tr>
                    @if ($bulk)<th class="c-check"><input type="checkbox" class="form-check-input" id="checkAll" aria-label="{{ __('SelectAll') }}"></th>@endif
                    @foreach (['RequestNumber', 'Description', 'Equipment', 'Department', 'CreatedBy', 'Priority', 'Status', 'Technician', 'CreatedAt'] as $heading)
                        <th>{{ __($heading) }}</th>
                    @endforeach
                    <th></th>
                </tr>
            </thead>
            <tbody id="requestRows">
                @forelse ($requests as $r)
                    <tr id="req-{{ $r->id }}">
                        @if ($bulk)<td class="c-check"><input type="checkbox" class="form-check-input row-check" name="ids[]" value="{{ $r->id }}" form="bulkForm" aria-label="{{ $r->request_number }}"></td>@endif
                        <td data-label="{{ __('RequestNumber') }}">
                            <a class="text-nowrap" href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a>
                            @if ($r->is_preventive)
                                <span class="badge bg-info text-dark">{{ __('Preventive') }}</span>
                            @endif
                            @if ($r->food_safety_impact)
                                <span class="badge bg-danger fs-badge" title="{{ __('FoodSafetyImpactHint') }}">🛡 {{ __('FoodSafetyShort') }}</span>
                            @endif
                            @if ($r->is_temporary_repair)
                                <span class="badge bg-warning text-dark">{{ __('TemporaryRepair') }}</span>
                            @endif
                        </td>
                        <td data-label="{{ __('Description') }}" class="text-truncate" style="max-width:260px">{{ $r->description }}</td>
                        <td data-label="{{ __('Equipment') }}">{{ $r->equipment?->name ?? '-' }}</td>
                        <td data-label="{{ __('Department') }}">{{ $r->department?->localized_name }}</td>
                        <td data-label="{{ __('CreatedBy') }}">{{ $r->createdBy?->full_name }}</td>
                        <td data-label="{{ __('Priority') }}" class="c-prio">{{ $r->priority->toBadge() }}</td>
                        <td data-label="{{ __('Status') }}" class="c-status">{{ $r->status->toBadge() }} <x-due-badge :request="$r" /></td>
                        <td data-label="{{ __('Technician') }}" class="c-tech">{{ $r->assignedTechnician?->full_name }}</td>
                        <td data-label="{{ __('CreatedAt') }}" class="text-nowrap">{{ $r->created_at->format('Y-m-d H:i') }}</td>
                        <td class="c-actions"><a class="btn btn-sm btn-outline-primary" href="{{ route('requests.show', $r) }}">{{ __('View') }}</a></td>
                    </tr>
                @empty
                    <x-empty-row :cols="$bulk ? 11 : 10" class="empty-row" />
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $requests->links() }}

    <x-slot:scripts>
        @if ($bulk)
            <x-script src="js/pages/requests-bulk.js" />
        @endif
        <x-script src="js/pages/requests-live.js" :config="[
            'channel' => $channel,
            'bulk' => $bulk,
            'filter' => ['status' => $status?->value, 'overdue' => $overdue, 'foodSafety' => $foodSafety],
            'countDepartments' => match (true) {
                ! $countable => [],
                $departmentId !== null => [$departmentId],
                $branchId !== null => \App\Models\Department::remembered()->where('branch_id', $branchId)->pluck('id'),
                default => null,
            },
            'canInsert' => $countable && $status === null && ! $overdue && ! $foodSafety && $departmentId === null && $branchId === null && $requests->onFirstPage(),
            't' => collect(['RequestNumber', 'Description', 'Equipment', 'Department', 'CreatedBy', 'Priority', 'Status', 'Technician', 'CreatedAt', 'Overdue', 'NewRequest', 'RequestUpdated', 'View', 'FoodSafetyShort'])->mapWithKeys(fn ($key) => [$key => __($key)]),
        ]" />
    </x-slot:scripts>
</x-layouts.app>
