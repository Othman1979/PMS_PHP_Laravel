<form method="get" action="{{ route('reports.show', $report->key()) }}" class="card card-body report-filters report-noprint mb-3">
    <div class="row g-2 align-items-end">
        @if ($filters->has('from'))
            <x-form.input name="from" id="f_from" :label="__('From')" label-class="mb-1" type="date" :value="$filters->from" class="form-control-sm" wrap="col-6 col-md-auto" />
            <x-form.input name="to" id="f_to" :label="__('To')" label-class="mb-1" type="date" :value="$filters->to" class="form-control-sm" wrap="col-6 col-md-auto" />
        @endif
        @foreach ([
            ['branch_id', 'f_branch', __('Branch'), $branches, 'localized_name', $filters->branchId],
            ['department_id', 'f_department', __('Department'), $departments, 'localized_name', $filters->departmentId],
            ['equipment_id', 'f_equipment', __('Equipment'), $equipmentList, fn ($e) => $e->code.' — '.$e->name.($e->department ? ' · '.$e->department->localized_name : ''), $filters->equipmentId],
            ['technician_id', 'f_technician', __('Technician'), $technicians, 'full_name', $filters->technicianId],
            ['fault_type_id', 'f_fault_type', __('FaultType'), $faultTypes, 'localized_name', $filters->faultTypeId],
            ['fault_cause_id', 'f_fault_cause', __('FaultCause'), $faultCauses, 'localized_name', $filters->faultCauseId],
            ['state', 'f_state', __('RequestState'), ['open' => __('Open'), 'closed' => __('ClosedRequests')], null, $filters->state],
            ['spare_part_id', 'f_part', __('SparePart'), $spareParts, 'name', $filters->sparePartId],
            ['movement_type', 'f_movement', __('MovementType'), $movementTypes, null, $filters->movementType],
        ] as [$name, $id, $label, $options, $text, $value])
            @if ($filters->has($name))
                <x-form.select :$name :$id :$label label-class="mb-1" :$options :$text :$value :placeholder="$name === 'branch_id' ? __('AllBranches') : '—'" class="form-select-sm" wrap="col-6 col-md-auto" />
            @endif
        @endforeach
        <div class="col-12 col-md-auto d-flex gap-2">
            <button class="btn btn-primary btn-sm flex-fill">{{ __('RunReport') }}</button>
            <a href="{{ route('reports.show', $report->key()) }}" class="btn btn-outline-secondary btn-sm flex-fill">{{ __('Reset') }}</a>
        </div>
    </div>
</form>
