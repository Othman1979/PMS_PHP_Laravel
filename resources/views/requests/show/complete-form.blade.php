@php
    $partLabel = fn ($part) => $part->name.($part->part_number ? ' ('.$part->part_number.')' : '').' — '.__('InStock').': '.$part->quantity;
    $partRows = array_values((array) old('parts')) ?: [[]];
    $showMore = old('technician_notes') || old('is_temporary_repair') || array_filter(array_merge(...array_map(array_values(...), $partRows))) || $errors->hasAny(['parts', 'parts.*', 'permanent_repair_due']);
@endphp
<div class="card mb-3 border-success">
    <div class="card-header bg-success text-white"><strong>{{ __('MarkComplete') }}</strong></div>
    <div class="card-body">
        <form action="{{ route('requests.complete', $mr) }}" method="post" id="completeForm" data-draft-key="{{ $draftKey }}">
            @csrf
            <div class="alert alert-info py-2 small d-none justify-content-between align-items-center" id="draftNotice">
                <span>{{ __('DraftRestored') }}</span>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="draftDiscard">{{ __('DiscardDraft') }}</button>
            </div>
            @if ($checklist)
                <h6>{{ __('FillChecklist') }}: {{ $checklist->localized_name }}</h6>
                @foreach ($checklist->items as $item)
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="check[{{ $item->id }}]" value="1" id="check_{{ $item->id }}" @checked(old('check.'.$item->id))>
                        <label class="form-check-label" for="check_{{ $item->id }}">{{ $item->localized_text }}</label>
                        <input class="form-control form-control-sm" name="check_note[{{ $item->id }}]" value="{{ old('check_note.'.$item->id) }}" placeholder="{{ __('NoteOptional') }}">
                    </div>
                @endforeach
                <hr>
            @endif
            @if ($faultTypes->isNotEmpty())
                <x-form.select name="fault_type_id" :label="__('FaultType')" :options="$faultTypes" :value="$mr->fault_type_id" placeholder="—" wrap="mb-2" />
            @endif
            @if ($faultCauses->isNotEmpty())
                <x-form.select name="fault_cause_id" :label="__('FaultCause')" :options="$faultCauses" placeholder="—" wrap="mb-2" />
            @endif
            @if ($team->count() > 1)
                <fieldset class="mb-3">
                    <legend class="fs-6">{{ __('ConfirmActualParticipants') }}</legend>
                    @foreach ($team as $member)
                        <label class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="worked_technician_ids[]" value="{{ $member->user_id }}" @checked(in_array($member->user_id, old('worked_technician_ids', [$mr->assigned_technician_id])))>
                            <span class="form-check-label">{{ $member->user->full_name }}</span>
                        </label>
                    @endforeach
                </fieldset>
            @endif
            @if ($repairActions->isNotEmpty())
                <x-form.select name="repair_action_id" :label="__('RepairAction')" :options="$repairActions" placeholder="—" wrap="mb-2" />
                <x-form.textarea name="resolution_notes" rows="2" wrap="mb-2" maxlength="2000" placeholder="{{ __('NoteOptional') }}" />
            @else
                <x-form.textarea name="resolution_notes" :label="__('ResolutionNotes')" wrap="mb-2" placeholder="{{ __('CompleteHint') }}" />
            @endif

            <details class="mb-3" id="completeMore" @if ($showMore) open @endif>
                <summary class="fw-semibold mb-2">{{ __('MoreDetails') }}</summary>
                <x-form.textarea name="technician_notes" :label="__('TechnicianNotes')" rows="2" wrap="mb-2" />
                @unless ($user->isTechnician())
                    <x-form.input name="cost_labor" :label="__('CostLabor')" :value="0" wrap="mb-2" type="number" step="0.01" min="0" />
                @endunless
                <x-form.check name="is_temporary_repair" :label="__('TemporaryRepair')" :hint="__('TemporaryRepairHint')" wrap="mb-2" />
                <div @class(['d-none' => ! old('is_temporary_repair')]) id="permanentDueBox">
                    <x-form.input name="permanent_repair_due" :label="__('PermanentRepairDue')" wrap="mb-2" type="date" min="{{ today()->addDay()->toDateString() }}" />
                </div>
                <label class="form-label">{{ __('SparePartsUsed') }}</label>
                @if ($mr->equipment?->food_contact)
                    <div class="form-text mb-1">{{ __('FoodGradeOnlyHint') }}</div>
                @endif
                <div id="partsContainer" data-pick="{{ __('PickPartFromList') }}">
                    @foreach ($partRows as $i => $row)
                        @php $part = $spareParts->find($row['spare_part_id'] ?? null); @endphp
                        <div class="row g-2 mb-1 part-row">
                            <div class="col-8">
                                <input type="hidden" name="parts[{{ $i }}][spare_part_id]" value="{{ $part?->id }}" class="part-id">
                                <input type="text" list="partsList" value="{{ $part ? $partLabel($part) : '' }}" class="form-control form-control-sm part-search" placeholder="{{ __('SearchPartPlaceholder') }}" autocomplete="off">
                            </div>
                            <div class="col-4">
                                <input name="parts[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" type="number" min="1" class="form-control form-control-sm part-qty" placeholder="{{ __('Quantity') }}">
                            </div>
                        </div>
                    @endforeach
                </div>
                <datalist id="partsList">
                    @foreach ($spareParts->where('quantity', '>', 0) as $part)
                        <option value="{{ $partLabel($part) }}" data-id="{{ $part->id }}"></option>
                    @endforeach
                </datalist>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="addPart">+ {{ __('AddPart') }}</button>
            </details>
            <button type="submit" class="btn btn-success btn-lg w-100">{{ __('MarkComplete') }}</button>
        </form>
    </div>
</div>
