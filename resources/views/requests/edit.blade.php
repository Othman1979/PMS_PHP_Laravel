<x-layouts.app :title="__('EditRequest')">
    <h2>{{ __('EditRequest') }} {{ $mr->request_number }}</h2>
    <div class="row">
        <div class="col-lg-7">
            <form method="post" action="{{ route('requests.update', $mr) }}">
                @csrf @method('put')
                <input type="hidden" name="loaded_at" value="{{ old('loaded_at', $mr->updated_at?->format('Y-m-d H:i:s')) }}">
                @error('loaded_at')<div class="alert alert-warning">{{ $message }}</div>@enderror
                <div class="mb-3">
                    <label class="form-label" for="status">{{ __('Status') }}</label>
                    <select id="status" name="status" class="form-select" required>
                        @foreach ($statuses as $s)
                            <option value="{{ $s->value }}" @selected(old('status', $mr->status->value) === $s->value)>{{ $s->label() }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">{{ __('EditRequest_StatusHint') }}</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="department_id">{{ __('Department') }}</label>
                    <select id="department_id" name="department_id" class="form-select" required>
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}" @selected((int) old('department_id', $mr->department_id) === $d->id)>{{ $d->localized_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="equipment_id">{{ __('Equipment') }} {{ __('Optional') }}</label>
                    <select id="equipment_id" name="equipment_id" class="form-select">
                        <option value="">{{ __('OtherNoEquipment') }}</option>
                        @foreach ($equipment as $e)
                            <option value="{{ $e->id }}" data-department="{{ $e->department_id }}" @selected((int) old('equipment_id', $mr->equipment_id) === $e->id)>{{ $e->code }} - {{ $e->name }}{{ $e->department ? ' · '.$e->department->localized_name : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3 form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="food_safety_impact" value="1" id="food_safety_impact" @checked(old('food_safety_impact', $mr->food_safety_impact))>
                    <label class="form-check-label fw-semibold" for="food_safety_impact">{{ __('FoodSafetyImpactQuestion') }}</label>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="location">{{ __('FaultLocation') }} — {{ __('GeneralFault') }}</label>
                    <input class="form-control" id="location" name="location" value="{{ old('location', $mr->location) }}" maxlength="255">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="description">{{ __('Description') }}</label>
                    <textarea id="description" name="description" class="form-control" rows="4" required maxlength="2000">{{ old('description', $mr->description) }}</textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="priority_id">{{ __('Priority') }}</label>
                        <select id="priority_id" name="priority_id" class="form-select" required>
                            @foreach ($priorities as $p)
                                <option value="{{ $p->id }}" @selected((int) old('priority_id', $mr->priority_id) === $p->id)>{{ $p->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    @foreach ([
                        'fault_type_id' => ['FaultType', $faultTypes],
                        'fault_cause_id' => ['FaultCause', $faultCauses],
                        'repair_action_id' => ['RepairAction', $repairActions],
                        'postpone_reason_id' => ['PostponeReason', $postponeReasons],
                    ] as $field => [$label, $options])
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="{{ $field }}">{{ __($label) }} {{ __('Optional') }}</label>
                            <select id="{{ $field }}" name="{{ $field }}" class="form-select">
                                <option value="">—</option>
                                @foreach ($options as $o)
                                    <option value="{{ $o->id }}" @selected((int) old($field, $mr->{$field}) === $o->id)>{{ $o->localized_name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                <div class="mb-3">
                    <label class="form-label" for="resolution_notes">{{ __('ResolutionNotes') }} {{ __('Optional') }}</label>
                    <textarea id="resolution_notes" name="resolution_notes" class="form-control" rows="3" maxlength="2000">{{ old('resolution_notes', $mr->resolution_notes) }}</textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="technician_notes">{{ __('TechnicianNotes') }} {{ __('Optional') }}</label>
                    <textarea id="technician_notes" name="technician_notes" class="form-control" rows="3" maxlength="2000">{{ old('technician_notes', $mr->technician_notes) }}</textarea>
                </div>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
                <a href="{{ route('requests.show', $mr) }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
            </form>
        </div>
    </div>

    <x-slot:scripts>
        @include('requests.partials.equipment-filter-script')
    </x-slot:scripts>
</x-layouts.app>
