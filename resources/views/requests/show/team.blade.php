<details class="mb-3">
    <summary>{{ __('ManageTeam') }}</summary>
    <form action="{{ route('requests.team', $mr) }}" method="post" class="mt-2">
        @csrf
        <x-form.select name="lead_id" :label="__('TransferLead')" :options="$technicians" text="full_name" :placeholder="__('KeepCurrentLead')" />
        <p class="mb-1">{{ __('AddParticipants') }}</p>
        @foreach ($technicians->whereNotIn('id', $mr->technicianIds()) as $t)
            <label class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="technician_ids[]" value="{{ $t->id }}">
                <span class="form-check-label">{{ $specialtyName($t) }}</span>
            </label>
        @endforeach
        <button class="btn btn-primary mt-2">{{ __('Save') }}</button>
    </form>
</details>
