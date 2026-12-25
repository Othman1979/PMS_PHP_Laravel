<form action="{{ route('requests.assign', $mr) }}" method="post" class="mb-3">
    @csrf
    <input type="hidden" name="sent_from" value="assign">
    <x-form.select name="technician_id" :label="__('LeadTechnician')" :options="$technicians" :text="$specialtyName" :value="$suggested?->id" :placeholder="__('AssignTechnician')" :wrap="false" class="mb-1" required />
    @if ($suggested)
        <div class="form-text mb-2">{{ __('SuggestedTechnician') }}: <strong>{{ $suggested->full_name }}</strong></div>
    @endif
    <details class="mb-3">
        <summary>{{ __('AddParticipants') }}</summary>
        @foreach ($technicians as $t)
            <label class="form-check mt-2">
                <input type="checkbox" class="form-check-input" name="technician_ids[]" value="{{ $t->id }}" @checked(in_array($t->id, old('technician_ids', [])))>
                <span class="form-check-label">{{ $specialtyName($t) }}</span>
            </label>
        @endforeach
    </details>
    <textarea name="note" class="form-control mb-2" rows="2" maxlength="1000" placeholder="{{ __('NoteForTechnician') }}">{{ old('sent_from') === 'assign' ? old('note') : '' }}</textarea>
    <button class="btn btn-primary w-100">{{ __('Assign') }}</button>
</form>
