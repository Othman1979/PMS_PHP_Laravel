@php
    use App\Enums\RequestStatus as S;
    use App\Enums\Role;
    $status = $mr->status;
    $isCoordinator = $user->canManage();
    $isLead = $mr->isLeadTechnician($user);
    $isParticipant = $mr->hasTechnician($user);
    $team = $mr->activeTeamMembers();
    $canComplete = $isLead && in_array($status, [S::InProgress, S::WaitingParts], true);
    $draftKey = 'cmms.draft.complete.'.$mr->id;
    $specialtyName = fn ($technician) => $technician->full_name.($technician->specialtyLabel() ? ' — '.$technician->specialtyLabel() : '');
    $isolated = fn (string $text) => new \Illuminate\Support\HtmlString('<bdi dir="ltr" class="text-nowrap">'.e($text).'</bdi>');
    $fmt = fn ($date) => $date === null ? '' : $isolated($date->format('Y-m-d H:i'));
    $withDate = fn (string $sentence, $date) => new \Illuminate\Support\HtmlString(str_replace('{0}', $isolated($date?->format('Y-m-d') ?? '-'), e(__($sentence))));
    $elapsed = fn ($date) => str_replace('{0}', $date->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]), __('ElapsedSince'));
    $liveChannel = match (true) {
        $user->canWatchAllRequests() => 'staff',
        $user->isTechnician() => 'technician.'.$user->id,
        $user->hasRole(Role::DepartmentManager) => 'department.'.$user->department_id,
        default => 'user.'.$user->id,
    };
@endphp
<x-layouts.app :title="__('RequestDetails')">
    <x-page-header title-class="h4" class="flex-wrap gap-2" data-live-reload="{{ $liveChannel }}" data-live-self="{{ $mr->id }}">
        <x-slot:title>
            {{ $mr->request_number }}
            {{ $status->toBadge('fs-6') }}
            {{ $mr->priority->toBadge('fs-6') }}
            <x-due-badge :request="$mr" class="fs-6" />
            @if ($mr->is_preventive)
                <span class="badge bg-info text-dark fs-6">{{ __('Preventive') }}</span>
            @endif
            @if ($mr->food_safety_impact)
                <span class="badge bg-danger fs-6" title="{{ __('FoodSafetyImpactHint') }}">{{ __('FoodSafetyImpact') }}</span>
            @endif
            @if ($mr->is_temporary_repair)
                <span class="badge bg-warning text-dark fs-6">{{ __('TemporaryRepair') }}</span>
            @endif
            @if ($mr->isArchived())
                <span class="badge bg-secondary fs-6">{{ __('Archived') }}</span>
            @endif
            @if ($mr->followUpOf)
                <a class="badge bg-secondary fs-6 text-decoration-none" href="{{ route('requests.show', $mr->followUpOf) }}">{{ __('FollowUpOf') }} {{ $mr->followUpOf->request_number }}</a>
            @endif
        </x-slot:title>
        <div class="d-flex gap-2">
            @if ($user->isAdmin())
                <a href="{{ route('requests.edit', $mr) }}" class="btn btn-outline-primary">{{ __('EditRequest') }}</a>
            @endif
            <a href="{{ $user->isTechnician() ? route('requests.mine') : route('requests.index') }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
        </div>
    </x-page-header>

    @if ($mr->equipment?->isCalibrationExpired())
        <div class="alert alert-danger"><strong>{{ __('Calibration_Expired') }}:</strong> {{ $withDate('CalibrationExpiredNotice', $mr->equipment->next_calibration_date) }}</div>
    @endif
    @if ($mr->followUps->isNotEmpty())
        <div class="alert alert-warning">
            {{ $mr->permanent_repair_due ? $withDate('TemporaryRepairNote', $mr->permanent_repair_due) : __('TemporaryRepair') }}
            @foreach ($mr->followUps as $f)
                — <a href="{{ route('requests.show', $f) }}">{{ $f->request_number }}</a> {{ $f->status->toBadge() }}
            @endforeach
        </div>
    @endif
    @if ($mr->is_under_warranty || $mr->equipment?->isUnderWarranty())
        <div class="alert alert-warning">{{ $withDate('AutoWarrantyNotice', $mr->equipment?->warranty_end) }}</div>
    @endif

    @include('requests.show.phone-summary')

    <div class="row g-4">
        <div class="col-lg-7">
            @include('requests.show.details')
            @if ($mr->attachments->isNotEmpty())
                @include('requests.show.attachments')
            @endif
            @if ($mr->partsUsed->isNotEmpty())
                @include('requests.show.parts-used')
            @endif
            @if ($mr->checklistResults->isNotEmpty())
                @include('requests.show.checklist-results')
            @endif
        </div>

        <div class="col-lg-5 order-first order-lg-last">
            @include('requests.show.actions')
            @if ($mr->requiresRelease())
                @include('requests.show.release')
            @endif
            @if ($mr->food_safety_impact && $user->canApproveFoodSafety())
                @include('requests.show.food-safety-decision')
            @endif
            @if ($canComplete)
                @include('requests.show.complete-form')
            @endif
            @if ($user->hasRole(Role::Admin) && in_array($status, [S::Completed, S::Closed], true))
                <x-card :title="__('SetLaborCost')" class="mb-3">
                    <div class="card-body">
                        <form action="{{ route('requests.labor-cost', $mr) }}" method="post" class="d-flex gap-2">
                            @csrf
                            <input name="cost_labor" type="number" step="0.01" min="0" required class="form-control" value="{{ old('cost_labor', number_format((float) $mr->cost_labor, 2, '.', '')) }}" aria-label="{{ __('CostLabor') }}">
                            <button class="btn btn-outline-primary text-nowrap">{{ __('Save') }}</button>
                        </form>
                    </div>
                </x-card>
            @endif
            @if ($status !== S::Cancelled)
                <x-card :title="__('AddComment')" class="mb-3">
                    <div class="card-body">
                        <form action="{{ route('requests.comment', $mr) }}" method="post">
                            @csrf
                            <input type="hidden" name="sent_from" value="comment">
                            <textarea name="note" class="form-control mb-2" rows="2" required maxlength="1000" placeholder="{{ __('CommentPlaceholder') }}">{{ old('sent_from') === 'comment' ? old('note') : '' }}</textarea>
                            <button class="btn btn-outline-primary">{{ __('AddComment') }}</button>
                        </form>
                    </div>
                </x-card>
            @endif
            @include('requests.show.timeline')
        </div>
    </div>

    @if ($isLead)
        <x-slot:scripts>
            <x-script src="js/pages/request-complete.js" data-draft="{{ $draftKey }}" />
        </x-slot:scripts>
    @endif
</x-layouts.app>
