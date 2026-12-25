@php
    $doneLink = \App\Support\RowLinks::to('pm.done');
    $editLink = \App\Support\RowLinks::to('pm.edit');
    $destroyLink = \App\Support\RowLinks::to('pm.destroy');
@endphp
<x-layouts.app :title="__('PMPlans')">
    <x-page-header :title="__('PMPlans')" class="flex-wrap gap-2">
        <div>
            <form action="{{ route('pm.generate') }}" method="post" class="d-inline">
                @csrf
                <button class="btn btn-outline-primary">{{ __('GenerateNow') }}</button>
            </form>
            <a class="btn btn-primary" href="{{ route('pm.create') }}">+ {{ __('AddPlan') }}</a>
        </div>
    </x-page-header>

    <x-search :value="$q" />
    <form id="doneForm" method="post">@csrf</form>
    <form id="deleteForm" method="post" onsubmit="return confirm(@js(__('AreYouSure')))">@csrf @method('DELETE')</form>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>{{ __('Equipment') }}</th><th>{{ __('Department') }}</th><th>{{ __('Description') }}</th><th>{{ __('Strategy') }}</th>
                    <th>{{ __('FrequencyDays') }}</th><th>{{ __('LastExecuted') }}</th><th>{{ __('NextDueDate') }}</th><th>{{ __('LinkedChecklist') }}</th>
                    <th>{{ __('Status') }}</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($plans as $p)
                    @php $overdue = $p->isOverdue(); @endphp
                    <tr @class(['table-danger' => $overdue])>
                        <td>{{ $p->equipment?->name }}<br><small class="text-muted">{{ $p->equipment?->code }}</small></td>
                        <td>{{ $p->equipment?->department?->localized_name }}</td>
                        <td>{{ $p->localized_task }}</td>
                        <td>{{ $p->strategy->label() }}</td>
                        <td>{{ $p->frequency_days }}</td>
                        <td>{{ $p->last_executed_date?->format('Y-m-d') }}</td>
                        <td>
                            {{ $p->next_due_date->format('Y-m-d') }}
                            @if ($overdue)
                                <span class="badge bg-danger">{{ __('Overdue') }}</span>
                            @elseif ($p->dueSoon())
                                <span class="badge bg-warning text-dark">{{ __('DueSoon') }}</span>
                            @endif
                        </td>
                        <td>{{ $p->checklist?->localized_name }}</td>
                        <td><span @class(['badge', 'bg-success' => $p->is_active, 'bg-secondary' => ! $p->is_active])>{{ $p->is_active ? __('Active') : __('Inactive') }}</span></td>
                        <td class="text-nowrap">
                            <button form="doneForm" formaction="{{ $doneLink($p->id) }}" class="btn btn-sm btn-outline-success" title="{{ __('MarkDone') }}">✓</button>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ $editLink($p->id) }}">{{ __('Edit') }}</a>
                            <button form="deleteForm" formaction="{{ $destroyLink($p->id) }}" class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</button>
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="10" />
                @endforelse
            </tbody>
        </table>
    </div>
    <x-more-rows :rows="$plans" />

    <x-slot:scripts>
        <x-script src="js/pages/long-list.js" />
    </x-slot:scripts>
</x-layouts.app>
