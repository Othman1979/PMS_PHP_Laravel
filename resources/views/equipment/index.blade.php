@php
    $canManage = auth()->user()->can(\App\Enums\Permission::EquipmentManage);
    $showLink = \App\Support\RowLinks::to('equipment.show');
    $editLink = \App\Support\RowLinks::to('equipment.edit');
    $departmentNames = $equipment->pluck('department')->filter()->unique('id')->mapWithKeys(fn ($d) => [$d->id => $d->localized_name]);
    $chosen = request()->only('branch_id', 'department_id', 'category', 'status', 'q');
    $categoryLabels = \App\Enums\EquipmentCategory::options();
@endphp
<x-layouts.app :title="__('EquipmentRegistry')">
    <x-page-header :title="__('EquipmentRegistry')" class="flex-wrap gap-2">
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-success" href="{{ route('equipment.export', ['format' => 'xlsx'] + $chosen) }}">{{ __('Export') }} {{ __('ExportExcel') }}</a>
            <a class="btn btn-outline-danger" href="{{ route('equipment.export', ['format' => 'pdf'] + $chosen) }}" target="_blank" rel="noopener">{{ __('Export') }} {{ __('ExportPdf') }}</a>
            @if ($canManage)
                <div class="dropdown">
                    <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">{{ __('Import') }}</button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('equipment.import.template') }}" data-no-dialog download>{{ __('DownloadTemplate') }}</a></li>
                        <li><a class="dropdown-item" href="{{ route('equipment.import.create') }}">{{ __('ImportEquipment') }}</a></li>
                    </ul>
                </div>
                <a class="btn btn-outline-dark" target="_blank" href="{{ route('equipment.labels', $chosen) }}">{{ __('PrintQrLabels') }} (<span data-total>{{ $total }}</span>)</a>
                <a class="btn btn-primary" href="{{ route('equipment.create') }}">+ {{ __('AddEquipment') }}</a>
            @endif
        </div>
    </x-page-header>

    <form method="get" class="row g-2 mb-3">
        <div class="col-auto"><input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="{{ __('Search') }}"></div>
        @if ($branches->isNotEmpty())
            <div class="col-auto"><select name="branch_id" class="form-select" aria-label="{{ __('Branch') }}"><x-form.options :options="$branches" :value="$branchId" :placeholder="__('AllBranches')" /></select></div>
        @endif
        <div class="col-auto"><select name="department_id" class="form-select"><x-form.options :options="$departments" :value="$departmentId" :placeholder="__('Department')" /></select></div>
        <div class="col-auto"><select name="category" class="form-select"><x-form.options :options="\App\Enums\EquipmentCategory::cases()" :value="$category" :placeholder="__('Category')" /></select></div>
        <div class="col-auto"><select name="status" class="form-select"><x-form.options :options="\App\Enums\EquipmentStatus::cases()" :value="$status" :placeholder="__('Status')" /></select></div>
        <div class="col-auto"><button class="btn btn-outline-secondary">{{ __('Filter') }}</button></div>
    </form>

    @if ($canManage)
        <form id="labelsForm" method="get" action="{{ route('equipment.labels') }}" target="_blank" class="label-select-bar mb-2" hidden>
            <span class="fw-semibold"><span data-selected-count>0</span> {{ __('SelectedEquipment') }}</span>
            <button type="submit" class="btn btn-warning btn-sm fw-bold">{{ __('PrintSelectedLabels') }}</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-clear-selection>{{ __('ClearSelection') }}</button>
        </form>
    @endif

    <div class="table-responsive" data-live-list="equipment">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    @if ($canManage)
                        <th class="label-check"><input type="checkbox" class="form-check-input" data-select-all title="{{ __('SelectAll') }}" aria-label="{{ __('SelectAll') }}"></th>
                    @endif
                    <th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Category') }}</th><th>{{ __('Department') }}</th>
                    <th>{{ __('Location') }}</th><th>{{ __('Status') }}</th><th>{{ __('Warranty') }}</th><th>{{ __('NextMaintenance') }}</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($equipment as $e)
                    <tr>
                        @if ($canManage)
                            <td class="label-check"><input type="checkbox" class="form-check-input" name="ids[]" value="{{ $e->id }}" form="labelsForm" aria-label="{{ $e->code }}"></td>
                        @endif
                        <td class="text-nowrap"><code>{{ $e->code }}</code>@if ($e->label_printed_at) <span class="badge text-bg-light border" title="{{ __('LabelPrintedOn', ['date' => $e->label_printed_at->format('Y-m-d')]) }}">QR ✓</span>@endif</td>
                        <td><a href="{{ $show = $showLink($e->id) }}">{{ $e->name }}</a></td>
                        <td>{{ $categoryLabels[$e->category->value] }}</td>
                        <td>{{ $departmentNames[$e->department_id] ?? '' }}</td>
                        <td>{{ $e->location }}</td>
                        <td>
                            {{ $e->status->toBadge() }}
                            @if ($e->isFoodSafetyRelevant() || $e->is_measuring_device)@include('equipment._food-safety-badges', ['equipment' => $e])@endif
                        </td>
                        <td>
                            @if ($e->isUnderWarranty())
                                <span class="badge bg-success">{{ $e->warranty_end->format('Y-m-d') }}</span>
                            @elseif ($e->warranty_end)
                                <span class="badge bg-secondary">{{ __('WarrantyExpired') }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>{{ $e->next_maintenance_date?->format('Y-m-d') }}</td>
                        <td class="text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="{{ $show }}">{{ __('View') }}</a>
                            @if ($canManage)
                                <a class="btn btn-sm btn-outline-secondary" href="{{ $editLink($e->id) }}">{{ __('Edit') }}</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row :cols="$canManage ? 10 : 9" />
                @endforelse
            </tbody>
        </table>
    </div>
    <x-more-rows :rows="$equipment" />

    <x-slot:scripts>
        <x-script src="js/pages/long-list.js" />
        @if ($canManage)
            <x-script src="js/pages/equipment-list.js" />
        @endif
    </x-slot:scripts>
</x-layouts.app>
