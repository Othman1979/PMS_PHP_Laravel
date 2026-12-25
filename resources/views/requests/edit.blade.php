<x-layouts.app :title="__('EditRequest')">
    <h2>{{ __('EditRequest') }} {{ $mr->request_number }}</h2>
    <div class="row">
        <div class="col-lg-7">
            <form method="post" action="{{ route('requests.update', $mr) }}">
                @csrf @method('put')
                <input type="hidden" name="loaded_at" value="{{ old('loaded_at', $mr->updated_at?->format('Y-m-d H:i:s')) }}">
                <x-form.select name="status" :label="__('Status')" :value="$mr->status" :options="$statuses" :hint="__('EditRequest_StatusHint')" required />
                <x-form.select name="department_id" :label="__('Department')" :value="$mr->department_id" :options="$departments" required />
                <x-form.select name="equipment_id" :label="__('Equipment').' '.__('Optional')">
                    @include('requests.partials.equipment-options', ['selectedEquipment' => $mr->equipment_id])
                </x-form.select>
                <x-form.check name="food_safety_impact" :label="__('FoodSafetyImpactQuestion')" label-class="fw-semibold" :checked="$mr->food_safety_impact" />
                <x-form.input name="location" :label="__('FaultLocation').' — '.__('GeneralFault')" :value="$mr->location" maxlength="255" />
                <x-form.textarea name="description" :label="__('Description')" :value="$mr->description" rows="4" required maxlength="2000" />
                <div class="row">
                    <x-form.select name="priority_id" :label="__('Priority')" :value="$mr->priority_id" :options="$priorities" :text="fn ($p) => $p->label()" wrap="col-md-6 mb-3" required />
                    @foreach ([
                        'fault_type_id' => ['FaultType', $faultTypes],
                        'fault_cause_id' => ['FaultCause', $faultCauses],
                        'repair_action_id' => ['RepairAction', $repairActions],
                        'postpone_reason_id' => ['PostponeReason', $postponeReasons],
                    ] as $field => [$label, $options])
                        <x-form.select :name="$field" :label="__($label).' '.__('Optional')" :value="$mr->{$field}" :$options placeholder="—" wrap="col-md-6 mb-3" />
                    @endforeach
                </div>
                <x-form.textarea name="resolution_notes" :label="__('ResolutionNotes').' '.__('Optional')" :value="$mr->resolution_notes" maxlength="2000" />
                <x-form.textarea name="technician_notes" :label="__('TechnicianNotes').' '.__('Optional')" :value="$mr->technician_notes" maxlength="2000" />
                <x-form.actions :cancel="route('requests.show', $mr)" />
            </form>
        </div>
    </div>

    <x-slot:scripts>
        <x-script src="js/pages/request-equipment.js" />
    </x-slot:scripts>
</x-layouts.app>
