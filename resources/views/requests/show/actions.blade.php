@php
    use App\Enums\RequestStatus as S;
    $notResolved = $mr->department_confirmation === \App\Enums\DepartmentConfirmation::NotResolved;
    $awaitsRelease = $mr->requiresRelease() && ! $mr->isReleased();
@endphp
<x-card :title="__('Actions')" class="mb-3">
    <div class="card-body">
        @if ($isCoordinator)
            @if (in_array($status, [S::New, S::Reopened], true))
                <x-post-button :action="route('requests.review', $mr)" class="btn btn-info btn-sm mb-2">{{ __('MarkUnderReview') }}</x-post-button>
            @endif
            @if ($status === S::Reopened && $notResolved)
                <div class="alert alert-warning small">{{ __('NotResolvedNextStepStaff') }}</div>
            @endif
            @if (in_array($status, [S::New, S::UnderReview, S::Reopened], true))
                @include('requests.show.assign')
            @endif
            @if ($mr->assigned_technician_id && $mr->isOpen())
                @include('requests.show.team')
            @endif
        @endif

        @if ($isParticipant && ! $isLead && $mr->isOpen())
            <p class="text-muted">{{ __('LeadControlsWorkflow') }}</p>
            @if (! $mr->teamMembers->firstWhere('user_id', $user->id)?->confirmed_at)
                <x-post-button :action="route('requests.participate', $mr)" form-class="mb-3" class="btn btn-primary w-100">{{ __('ConfirmParticipation') }}</x-post-button>
            @endif
        @endif

        @if ($isLead && $status === S::Assigned)
            @if ($notResolved)
                <div class="alert alert-warning small">{{ __('NotResolvedNextStep') }}</div>
            @endif
            <form action="{{ route('requests.accept-start', $mr) }}" method="post" class="mb-2" id="acceptStartForm">
                @csrf
                <p class="small text-muted mb-2">{{ __('AcceptAndStartHint') }}</p>
                <button class="btn btn-warning btn-lg w-100">▶ {{ __('AcceptAndStart') }}</button>
            </form>
            <x-post-button :action="route('requests.accept', $mr)" form-class="mb-3" class="btn btn-outline-primary w-100">{{ __('AcceptOnly') }}</x-post-button>
        @elseif ($isLead && $status === S::Accepted)
            <p class="small text-muted mb-2">{{ __('StartHint') }}</p>
            <x-post-button :action="route('requests.start', $mr)" form-class="mb-3" class="btn btn-warning btn-lg w-100">{{ __('StartWork') }}</x-post-button>
        @elseif ($isLead && $status === S::InProgress)
            <form action="{{ route('requests.wait-parts', $mr) }}" method="post" class="mb-3">
                @csrf
                @if ($postponeReasons->isNotEmpty())
                    <x-form.select name="postpone_reason_id" :label="__('PostponeReason')" :options="$postponeReasons" placeholder="—" :wrap="false" class="mb-2" required />
                @endif
                <input name="note" class="form-control mb-2" maxlength="1000" placeholder="{{ __('NoteOptional') }}">
                <button class="btn btn-outline-warning w-100">{{ __('Postpone') }}</button>
            </form>
        @elseif ($isLead && $status === S::WaitingParts)
            <x-post-button :action="route('requests.resume', $mr)" form-class="mb-3" class="btn btn-warning btn-lg w-100">{{ __('ResumeWork') }}</x-post-button>
        @endif

        @if ($isParticipant && in_array($status, [S::Accepted, S::InProgress, S::WaitingParts], true))
            <form action="{{ route('requests.note', $mr) }}" method="post" class="mb-3">
                @csrf
                <label class="form-label" for="progress-note">{{ __('AddNote') }}</label>
                <textarea id="progress-note" name="note" class="form-control mb-2" rows="3" required maxlength="1000" placeholder="{{ __('ProgressNotePlaceholder') }}"></textarea>
                <button class="btn btn-outline-primary w-100">{{ __('AddNote') }}</button>
            </form>
        @endif

        @if ($status === S::Completed && $mr->isRequesterSide($user))
            <div class="alert alert-info">{{ __('CompletedAwaitingConfirmation') }}</div>
            <x-post-button :action="route('requests.confirm', $mr)" :fields="['resolved' => 1]" form-class="mb-2" class="btn btn-success w-100">{{ __('MarkResolved') }}</x-post-button>
            <button type="button" class="btn btn-outline-danger w-100 mb-2" data-bs-toggle="collapse" data-bs-target="#notResolvedForm" aria-expanded="false">{{ __('MarkNotResolved') }}</button>
            <form action="{{ route('requests.confirm', $mr) }}" method="post" class="collapse border rounded p-2 mb-2" id="notResolvedForm">
                @csrf
                <input type="hidden" name="resolved" value="0">
                <label class="form-label small mb-1" for="notResolvedNote">{{ __('WhatIsStillWrong') }} <span class="text-danger">*</span></label>
                <textarea name="note" id="notResolvedNote" rows="2" class="form-control mb-2" required maxlength="1000"></textarea>
                <button class="btn btn-danger w-100">{{ __('SendBackToMaintenance') }}</button>
            </form>
        @endif

        @if ($isCoordinator && in_array($status, [S::Completed, S::Reopened], true))
            <x-post-button :action="route('requests.close', $mr)" class="btn btn-dark btn-sm mb-2" :disabled="$awaitsRelease" title="{{ $awaitsRelease ? __('Error_ReleaseRequired') : '' }}">{{ __('CloseRequest') }}</x-post-button>
            @if ($awaitsRelease)
                <div class="small text-warning-emphasis mb-2">{{ __('Error_ReleaseRequired') }}</div>
            @endif
        @endif

        @if ($mr->canReopen($user))
            <form action="{{ route('requests.reopen', $mr) }}" method="post" class="row g-2 mb-2">
                @csrf
                <div class="col-auto flex-grow-1"><input name="note" class="form-control form-control-sm" maxlength="1000" placeholder="{{ __('NoteOptional') }}"></div>
                <div class="col-auto"><button class="btn btn-outline-danger btn-sm">{{ __('ReopenRequest') }}</button></div>
            </form>
        @endif

        @if ($mr->canCancel($user))
            @php $cancelRefused = old('sent_from') === 'cancel'; @endphp
            <button type="button" class="btn btn-outline-secondary btn-sm mb-2" data-bs-toggle="collapse" data-bs-target="#cancelForm" aria-expanded="{{ $cancelRefused ? 'true' : 'false' }}">{{ __('CancelRequest') }}</button>
            <form action="{{ route('requests.cancel', $mr) }}" method="post" @class(['collapse border rounded p-2 mb-2', 'show' => $cancelRefused]) id="cancelForm">
                @csrf
                <input type="hidden" name="sent_from" value="cancel">
                <label class="form-label small mb-1" for="cancelReason">{{ __('CancelReason') }} <span class="text-danger">*</span></label>
                <textarea name="note" id="cancelReason" rows="2" @class(['form-control form-control-sm mb-2', 'is-invalid' => $cancelRefused && $errors->has('note')]) required maxlength="1000" placeholder="{{ __('CancelReasonPlaceholder') }}">{{ $cancelRefused ? old('note') : '' }}</textarea>
                @if ($cancelRefused)
                    @error('note')<span class="text-danger small">{{ $message }}</span>@enderror
                @endif
                <button class="btn btn-danger btn-sm" onclick="return confirm(@js(__('AreYouSure')))">{{ __('ConfirmCancelRequest') }}</button>
            </form>
        @endif

        @if ($status === S::Cancelled)
            @if ($user->isAdmin())
                <x-post-button :action="route('requests.destroy', $mr)" :fields="['_method' => 'DELETE']" :confirm="__('DeleteRequest_Confirm')" form-class="mb-2" class="btn btn-outline-danger btn-sm">{{ __('DeleteRequest') }}</x-post-button>
            @endif
            @if ($mr->cancel_reason)
                <div class="alert alert-secondary py-2 small mb-2">
                    <strong>{{ __('CancelReason') }}:</strong> {{ $mr->cancel_reason }}
                    <div class="text-muted">{{ $mr->cancelledBy?->full_name }} · {{ $fmt($mr->cancelled_at) }}</div>
                </div>
            @endif
        @endif
    </div>
</x-card>
