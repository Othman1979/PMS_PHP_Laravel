<x-layouts.app :title="__('NewMaintenanceRequest')">
    <h2>{{ __('NewMaintenanceRequest') }}</h2>
    <div class="row">
        <div class="col-lg-6">
            <form method="post" action="{{ route('requests.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="department_id">{{ __('Department') }}</label>
                    <select id="department_id" name="department_id" class="form-select" required>
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}" @selected((int) old('department_id', $defaultDepartment) === $d->id)>{{ $d->localized_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="equipment_id">{{ __('Equipment') }} {{ __('Optional') }}</label>
                    <select id="equipment_id" name="equipment_id" class="form-select">
                        <option value="">{{ __('OtherNoEquipment') }}</option>
                        @foreach ($equipment as $e)
                            <option value="{{ $e->id }}" data-department="{{ $e->department_id }}" data-food="{{ $e->isFoodSafetyRelevant() ? 1 : 0 }}" @selected((int) old('equipment_id', $selectedEquipment) === $e->id)>{{ $e->code }} - {{ $e->name }}{{ $e->department ? ' · '.$e->department->localized_name : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3 form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="food_safety_impact" value="1" id="food_safety_impact" @checked(old('food_safety_impact'))>
                    <label class="form-check-label fw-semibold" for="food_safety_impact">{{ __('FoodSafetyImpactQuestion') }}</label>
                    <div class="form-text">{{ __('FoodSafetyImpactHint') }}</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="location">{{ __('FaultLocation') }} — {{ __('GeneralFault') }}</label>
                    <input class="form-control mb-3" id="location" name="location" value="{{ old('location') }}" maxlength="255" placeholder="{{ __('FaultLocationHint') }}">
                    <label class="form-label" for="description">{{ __('Description') }}</label>
                    <textarea id="description" name="description" class="form-control" rows="4" required maxlength="2000">{{ old('description') }}</textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="priority_id">{{ __('Priority') }}</label>
                    <select id="priority_id" name="priority_id" class="form-select">
                        @foreach ($priorities as $p)
                            <option value="{{ $p->id }}" @selected((int) old('priority_id', $defaultPriority->id) === $p->id)>{{ $p->label() }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($faultTypes->isNotEmpty())
                    <div class="mb-3">
                        <label class="form-label" for="fault_type_id">{{ __('FaultType') }} {{ __('Optional') }}</label>
                        <select id="fault_type_id" name="fault_type_id" class="form-select">
                            <option value="">—</option>
                            @foreach ($faultTypes as $t)
                                <option value="{{ $t->id }}" @selected((int) old('fault_type_id') === $t->id)>{{ $t->localized_name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="mb-3">
                    <label class="form-label" for="files">{{ __('AttachFiles') }} {{ __('Optional') }}</label>
                    <input id="files" name="files[]" type="file" class="form-control" multiple accept="image/*,.pdf">
                </div>
                <button type="submit" class="btn btn-primary">{{ __('Submit') }}</button>
                <a href="{{ route('requests.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
            </form>
        </div>
    </div>

    <x-slot:scripts>
        <script>
            (() => {
                const department = document.getElementById('department_id');
                const equipment = document.getElementById('equipment_id');
                if (!department || !equipment) return;
                const listed = new Set([...department.options].map(o => o.value));
                const ownDepartment = option => option.dataset.department && listed.has(option.dataset.department) ? option.dataset.department : null;
                const preselected = equipment.selectedOptions[0];
                if (preselected && ownDepartment(preselected)) department.value = ownDepartment(preselected);
                const filter = () => {
                    for (const option of equipment.options) {
                        const hidden = ownDepartment(option) !== null && ownDepartment(option) !== department.value;
                        option.hidden = hidden;
                        option.disabled = hidden;
                    }
                    const chosen = equipment.selectedOptions[0];
                    if (chosen && chosen.disabled) equipment.value = '';
                };
                department.addEventListener('change', filter);
                equipment.addEventListener('change', () => {
                    const chosen = equipment.selectedOptions[0];
                    if (chosen && ownDepartment(chosen)) department.value = ownDepartment(chosen);
                });
                filter();
            })();
        </script>
    </x-slot:scripts>
</x-layouts.app>
