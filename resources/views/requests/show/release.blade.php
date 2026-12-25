@php $items = \App\Models\MaintenanceRequest::RELEASE_CHECKLIST; @endphp
@if ($mr->isReleased())
    <div class="card mb-3 border-success">
        <div class="card-header bg-success text-white"><strong>{{ __('EquipmentRelease') }}</strong> <small>HACCP</small></div>
        <div class="card-body">
            <ul class="list-unstyled mb-1">
                @foreach ($items as $item)
                    <li>✅ {{ __('Release_'.$item) }}</li>
                @endforeach
            </ul>
            <div class="small text-muted">{{ $mr->releasedBy?->full_name }} — {{ $fmt($mr->released_at) }}</div>
        </div>
    </div>
@elseif ($status === \App\Enums\RequestStatus::Completed && $mr->canRelease($user))
    <div class="card mb-3 border-warning">
        <div class="card-header bg-warning"><strong>{{ __('EquipmentRelease') }}</strong> <small>HACCP</small></div>
        <div class="card-body">
            <p class="small text-muted">{{ __('ReleaseHint') }}</p>
            <form action="{{ route('requests.release', $mr) }}" method="post">
                @csrf
                @foreach ($items as $item)
                    <x-form.check name="release[{{ $item }}]" id="release_{{ $item }}" value="1" :label="__('Release_'.$item)" :switch="false" wrap="mb-1" required />
                @endforeach
                <input name="release_notes" class="form-control form-control-sm my-2" maxlength="1000" placeholder="{{ __('NoteOptional') }}" value="{{ old('release_notes') }}">
                <button class="btn btn-success w-100">{{ __('SignRelease') }}</button>
            </form>
        </div>
    </div>
@endif
