@php
    use App\Enums\RequestStatus as S;
    use App\Enums\Role;
    $liveChannel = match (true) {
        $user->canWatchAllRequests() => 'staff',
        $user->isTechnician() => 'technician.'.$user->id,
        $user->hasRole(Role::DepartmentManager) => 'department.'.$user->department_id,
        default => 'user.'.$user->id,
    };
    $status = $mr->status;
    $isCoordinator = $user->canManage();
    $isAssignedTech = $mr->isLeadTechnician($user);
    $isParticipant = $mr->hasTechnician($user);
    $isRequesterSide = $mr->isRequesterSide($user);
    $canCancel = $mr->canCancel($user);
    $canReopen = $mr->canReopen($user);
    $canComplete = $isAssignedTech && in_array($status, [S::InProgress, S::WaitingParts], true);
    $canAddNote = $isParticipant && in_array($status, [S::Accepted, S::InProgress, S::WaitingParts], true);
    $requiresRelease = $mr->requiresRelease();
    $canRelease = $requiresRelease && ! $mr->isReleased() && $status === S::Completed && $mr->canRelease($user);
    $releaseBlocksClose = $requiresRelease && ! $mr->isReleased();
    $canDecideFoodSafety = $mr->food_safety_impact && $user->canApproveFoodSafety();
    $fmt = fn ($d) => $d?->format('Y-m-d H:i');
@endphp
<x-layouts.app :title="__('RequestDetails')">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3" data-live-reload="{{ $liveChannel }}" data-live-self="{{ $mr->id }}">
        <h2 class="h4 mb-0">
            {{ $mr->request_number }}
            <x-status-badge :status="$status" class="fs-6" />
            <x-status-badge :status="$mr->priority" class="fs-6" />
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
        </h2>
        <div class="d-flex gap-2">
            @if ($user->isAdmin())
                <a href="{{ route('requests.edit', $mr) }}" class="btn btn-outline-primary">{{ __('EditRequest') }}</a>
            @endif
            <a href="{{ $user->isTechnician() ? route('requests.mine') : route('requests.index') }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
        </div>
    </div>

    @if ($mr->equipment?->isCalibrationExpired())
        <div class="alert alert-danger"><strong>{{ __('Calibration_Expired') }}:</strong> {{ str_replace('{0}', $mr->equipment->next_calibration_date->format('Y-m-d'), __('CalibrationExpiredNotice')) }}</div>
    @endif
    @if ($mr->is_temporary_repair && $mr->followUps->isNotEmpty())
        <div class="alert alert-warning">
            {{ str_replace('{0}', $mr->permanent_repair_due?->format('Y-m-d') ?? '-', __('TemporaryRepairNote')) }}
            @foreach ($mr->followUps as $f)
                — <a href="{{ route('requests.show', $f) }}">{{ $f->request_number }}</a> <x-status-badge :status="$f->status" />
            @endforeach
        </div>
    @endif

    @if ($mr->is_under_warranty || $mr->equipment?->isUnderWarranty())
        <div class="alert alert-warning">{{ str_replace('{0}', $mr->equipment?->warranty_end?->format('Y-m-d') ?? '-', __('AutoWarrantyNotice')) }}</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><strong>{{ __('RequestDetails') }}</strong></div>
                <div class="table-responsive">
                <table class="table mb-0">
                    <tr><th style="width:35%">{{ __('Description') }}</th><td style="white-space:pre-line">{{ $mr->description }}</td></tr>
                    <tr><th>{{ __('Department') }}</th><td>{{ $mr->department?->localized_name }}</td></tr>
                    <tr>
                        <th>{{ __('Equipment') }}</th>
                        <td>
                            @if ($mr->equipment)
                                @if ($user->isTechnician())
                                    {{ $mr->equipment->name }}
                                @else
                                    <a href="{{ route('equipment.show', $mr->equipment) }}">{{ $mr->equipment->name }}</a>
                                @endif
                                <x-status-badge :status="$mr->equipment->status" />
                                <x-food-safety-badges :equipment="$mr->equipment" />
                                @if ($mr->equipment->location)
                                    <div class="small text-muted">📍 {{ __('Location') }}: <strong>{{ $mr->equipment->location }}</strong></div>
                                @endif
                            @else
                                {{ __('GeneralFault') }}
                                <div class="small text-muted">{{ $mr->location }}</div>
                            @endif
                        </td>
                    </tr>
                    @if ($mr->faultType || $mr->faultCause)
                        <tr><th>{{ __('FaultType') }} / {{ __('FaultCause') }}</th><td>{{ $mr->faultType?->localized_name ?? '-' }} / {{ $mr->faultCause?->localized_name ?? '-' }}</td></tr>
                    @endif
                    <tr>
                        <th>{{ __('Requester') }}</th>
                        <td>
                            {{ $mr->createdBy?->full_name }}
                            @if ($mr->createdBy?->phone)
                                <a class="btn btn-sm btn-outline-success ms-1" href="tel:{{ preg_replace('/[^0-9+]/', '', $mr->createdBy->phone) }}">📞 {{ __('Call') }} {{ $mr->createdBy->phone }}</a>
                            @endif
                        </td>
                    </tr>
                    <tr><th>{{ __('CreatedAt') }}</th><td>{{ $fmt($mr->created_at) }} <span class="text-muted small">({{ str_replace('{0}', $mr->created_at->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]), __('ElapsedSince')) }})</span></td></tr>
                    @if ($mr->due_at)
                        <tr><th>{{ __('DueAt') }}</th><td class="{{ $mr->isOverdue() ? 'text-danger fw-semibold' : '' }}">{{ $fmt($mr->due_at) }} <x-due-badge :request="$mr" /></td></tr>
                    @endif
                    <tr><th>{{ __('LeadTechnician') }}</th><td>{{ $mr->assignedTechnician?->full_name ?? '-' }} {{ $fmt($mr->assigned_at) }}</td></tr>
                    @if ($mr->activeTeamMembers()->count() > 1)
                        <tr><th>{{ __('RequestTeam') }}</th><td>
                            @foreach ($mr->activeTeamMembers() as $member)
                                <div class="mb-2">
                                    <strong>{{ $member->user->full_name }}</strong>
                                    — {{ $member->user_id === $mr->assigned_technician_id ? __('LeadTechnician') : __('Participant') }}
                                    @if ($member->user->specialtyLabel())<span class="text-muted"> · {{ $member->user->specialtyLabel() }}</span>@endif
                                    <div class="small text-muted">{{ $member->confirmed_at ? __('ParticipationConfirmed').' · '.$fmt($member->confirmed_at) : __('AwaitingParticipation') }}</div>
                                    @if ($member->worked_at)<div class="small text-success">{{ __('ActualParticipant') }}</div>@endif
                                </div>
                            @endforeach
                        </td></tr>
                    @endif
                    <tr><th>{{ __('AcceptedAt') }}</th><td>{{ $fmt($mr->accepted_at) }}</td></tr>
                    <tr><th>{{ __('StartedAt') }}</th><td>{{ $fmt($mr->started_at) }}</td></tr>
                    <tr><th>{{ __('CompletedAt') }}</th><td>{{ $fmt($mr->completed_at) }}</td></tr>
                    <tr><th>{{ __('Cost') }}</th><td>{{ __('CostLabor') }}: {{ number_format($mr->cost_labor, 2) }} | {{ __('CostParts') }}: {{ number_format($mr->cost_parts, 2) }} | <strong>{{ __('TotalCost') }}: {{ number_format($mr->totalCost(), 2) }}</strong></td></tr>
                    @if ($status === S::WaitingParts && $mr->postponeReason)
                        <tr><th>{{ __('PostponeReason') }}</th><td>{{ $mr->postponeReason->localized_name }}</td></tr>
                    @endif
                    @if ($mr->repairAction)
                        <tr><th>{{ __('RepairAction') }}</th><td>{{ $mr->repairAction->localized_name }}</td></tr>
                    @endif
                    @if ($mr->resolution_notes)
                        <tr><th>{{ __('ResolutionNotes') }}</th><td style="white-space:pre-line">{{ $mr->resolution_notes }}</td></tr>
                    @endif
                    @if ($mr->technician_notes)
                        <tr><th>{{ __('TechnicianNotes') }}</th><td style="white-space:pre-line">{{ $mr->technician_notes }}</td></tr>
                    @endif
                    @if ($mr->food_safety_impact)
                        <tr>
                            <th>{{ __('FoodSafetyDecision') }}</th>
                            <td>
                                @if ($mr->affected_product)<div><strong>{{ __('AffectedProduct') }}:</strong> {{ $mr->affected_product }}</div>@endif
                                @if ($mr->food_safety_decision)<div style="white-space:pre-line">{{ $mr->food_safety_decision }}</div>@else<span class="text-muted">{{ __('AwaitingFoodSafetyDecision') }}</span>@endif
                            </td>
                        </tr>
                    @endif
                    @if ($mr->is_temporary_repair)
                        <tr><th>{{ __('TemporaryRepair') }}</th><td>{{ __('PermanentRepairDue') }}: <strong>{{ $mr->permanent_repair_due?->format('Y-m-d') ?? '-' }}</strong></td></tr>
                    @endif
                    @if ($requiresRelease)
                        <tr>
                            <th>{{ __('EquipmentRelease') }}</th>
                            <td>
                                @if ($mr->isReleased())
                                    <span class="badge bg-success">{{ __('Released') }}</span> {{ $mr->releasedBy?->full_name }} — {{ $fmt($mr->released_at) }}
                                    @if ($mr->release_notes)<div class="small text-muted">{{ $mr->release_notes }}</div>@endif
                                @else
                                    <span class="badge bg-warning text-dark">{{ __('AwaitingRelease') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endif
                    @if (in_array($status, [S::Completed, S::Closed], true) && $mr->department_confirmation)
                        <tr><th>{{ __('DepartmentConfirmation') }}</th><td>{{ $mr->department_confirmation->label() }}</td></tr>
                    @endif
                </table>
                </div>
            </div>

            @if ($mr->attachments->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header"><strong>{{ __('Attachments') }}</strong></div>
                    <div class="card-body">
                        @foreach ($mr->attachments as $a)
                            @if (preg_match('/\.(jpe?g|png|gif|webp)$/i', $a->file_url))
                                <a href="{{ $a->file_url }}" target="_blank"><img src="{{ $a->file_url }}" alt="" class="img-thumbnail me-2 mb-2" style="max-height:120px"></a>
                            @else
                                <a href="{{ $a->file_url }}" target="_blank" class="btn btn-sm btn-outline-secondary me-2 mb-2">{{ $a->file_name ?? basename($a->file_url) }}</a>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($mr->partsUsed->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header"><strong>{{ __('SparePartsUsed') }}</strong></div>
                    <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>{{ __('SparePart') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('UnitCost') }}</th><th>{{ __('TotalCost') }}</th></tr></thead>
                        <tbody>
                            @foreach ($mr->partsUsed as $p)
                                <tr>
                                    <td>{{ $p->sparePart?->name }}</td>
                                    <td>{{ $p->quantity }}</td>
                                    <td>{{ number_format($p->unit_cost_at_use, 2) }}</td>
                                    <td>{{ number_format($p->quantity * $p->unit_cost_at_use, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                </div>
            @endif

            @if ($mr->checklistResults->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header"><strong>{{ __('ChecklistResults') }}</strong></div>
                    <div class="table-responsive">
                    <table class="table mb-0">
                        <tbody>
                            @foreach ($mr->checklistResults as $c)
                                <tr>
                                    <td>{{ $c->checklistItem?->localized_text }}</td>
                                    <td><span class="badge {{ $c->is_compliant ? 'bg-success' : 'bg-danger' }}">{{ $c->is_compliant ? __('Compliant') : __('NotCompliant') }}</span></td>
                                    <td>{{ $c->note }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5 order-first order-lg-last">
            <div class="card mb-3">
                <div class="card-header"><strong>{{ __('Actions') }}</strong></div>
                <div class="card-body">
                    @if ($isCoordinator && in_array($status, [S::New, S::Reopened], true))
                        <form action="{{ route('requests.review', $mr) }}" method="post" class="d-inline">
                            @csrf
                            <button class="btn btn-info btn-sm mb-2">{{ __('MarkUnderReview') }}</button>
                        </form>
                    @endif

                    @if ($isCoordinator && $status === S::Reopened && $mr->department_confirmation === \App\Enums\DepartmentConfirmation::NotResolved)
                        <div class="alert alert-warning small">{{ __('NotResolvedNextStepStaff') }}</div>
                    @endif
                    @if ($isCoordinator && in_array($status, [S::New, S::UnderReview, S::Reopened], true))
                        <form action="{{ route('requests.assign', $mr) }}" method="post" class="mb-3">
                            @csrf
                            <label class="form-label" for="technician_id">{{ __('LeadTechnician') }}</label>
                            <select id="technician_id" name="technician_id" class="form-select mb-1" required>
                                <option value="">{{ __('AssignTechnician') }}</option>
                                @foreach ($technicians as $t)
                                    <option value="{{ $t->id }}" @selected($suggested?->id === $t->id)>{{ $t->full_name }}{{ $t->specialtyLabel() ? ' — '.$t->specialtyLabel() : '' }}</option>
                                @endforeach
                            </select>
                            @if ($suggested)
                                <div class="form-text mb-2">{{ __('SuggestedTechnician') }}: <strong>{{ $suggested->full_name }}</strong></div>
                            @endif
                            <details class="mb-3">
                                <summary>{{ __('AddParticipants') }}</summary>
                                @foreach ($technicians as $t)
                                    <label class="form-check mt-2">
                                        <input type="checkbox" class="form-check-input" name="technician_ids[]" value="{{ $t->id }}" @checked(in_array($t->id, old('technician_ids', [])))>
                                        <span class="form-check-label">{{ $t->full_name }}{{ $t->specialtyLabel() ? ' — '.$t->specialtyLabel() : '' }}</span>
                                    </label>
                                @endforeach
                            </details>
                            <textarea name="note" class="form-control mb-2" rows="2" placeholder="{{ __('NoteForTechnician') }}"></textarea>
                            <button class="btn btn-primary w-100">{{ __('Assign') }}</button>
                        </form>
                    @endif

                    @if ($isCoordinator && $mr->assigned_technician_id && $mr->isOpen())
                        <details class="mb-3">
                            <summary>{{ __('ManageTeam') }}</summary>
                            <form action="{{ route('requests.team', $mr) }}" method="post" class="mt-2">
                                @csrf
                                <label class="form-label" for="lead_id">{{ __('TransferLead') }}</label>
                                <select id="lead_id" name="lead_id" class="form-select mb-3">
                                    <option value="">{{ __('KeepCurrentLead') }}</option>
                                    @foreach ($technicians as $t)
                                        <option value="{{ $t->id }}">{{ $t->full_name }}</option>
                                    @endforeach
                                </select>
                                <p class="mb-1">{{ __('AddParticipants') }}</p>
                                @foreach ($technicians as $t)
                                    @unless (in_array($t->id, $mr->technicianIds(), true))
                                        <label class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" name="technician_ids[]" value="{{ $t->id }}">
                                            <span class="form-check-label">{{ $t->full_name }}{{ $t->specialtyLabel() ? ' — '.$t->specialtyLabel() : '' }}</span>
                                        </label>
                                    @endunless
                                @endforeach
                                <button class="btn btn-primary mt-2">{{ __('Save') }}</button>
                            </form>
                        </details>
                    @endif

                    @if ($isParticipant && ! $isAssignedTech && $mr->isOpen())
                        <p class="text-muted">{{ __('LeadControlsWorkflow') }}</p>
                        @if (! $mr->teamMembers->firstWhere('user_id', $user->id)?->confirmed_at)
                            <form action="{{ route('requests.participate', $mr) }}" method="post" class="mb-3">
                                @csrf
                                <button class="btn btn-primary w-100">{{ __('ConfirmParticipation') }}</button>
                            </form>
                        @endif
                    @endif

                    @if ($isAssignedTech && $status === S::Assigned)
                        @if ($mr->department_confirmation === \App\Enums\DepartmentConfirmation::NotResolved)
                            <div class="alert alert-warning small">{{ __('NotResolvedNextStep') }}</div>
                        @endif
                        <form action="{{ route('requests.accept-start', $mr) }}" method="post" class="mb-2" id="acceptStartForm">
                            @csrf
                            <p class="small text-muted mb-2">{{ __('AcceptAndStartHint') }}</p>
                            <button class="btn btn-warning btn-lg w-100">▶ {{ __('AcceptAndStart') }}</button>
                        </form>
                        <form action="{{ route('requests.accept', $mr) }}" method="post" class="mb-3">
                            @csrf
                            <button class="btn btn-outline-primary w-100">{{ __('AcceptOnly') }}</button>
                        </form>
                    @endif

                    @if ($isAssignedTech && $status === S::Accepted)
                        <form action="{{ route('requests.start', $mr) }}" method="post" class="mb-3">
                            @csrf
                            <p class="small text-muted mb-2">{{ __('StartHint') }}</p>
                            <button class="btn btn-warning btn-lg w-100">{{ __('StartWork') }}</button>
                        </form>
                    @endif

                    @if ($isAssignedTech && $status === S::InProgress)
                        <form action="{{ route('requests.wait-parts', $mr) }}" method="post" class="mb-3">
                            @csrf
                            @if ($postponeReasons->isNotEmpty())
                                <label class="form-label" for="postpone_reason_id">{{ __('PostponeReason') }}</label>
                                <select id="postpone_reason_id" name="postpone_reason_id" class="form-select mb-2">
                                    <option value="">—</option>
                                    @foreach ($postponeReasons as $reason)
                                        <option value="{{ $reason->id }}" @selected((int) old('postpone_reason_id') === $reason->id)>{{ $reason->localized_name }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <input name="note" class="form-control mb-2" maxlength="1000" placeholder="{{ __('NoteOptional') }}">
                            <button class="btn btn-outline-warning w-100">{{ __('Postpone') }}</button>
                        </form>
                    @endif

                    @if ($isAssignedTech && $status === S::WaitingParts)
                        <form action="{{ route('requests.resume', $mr) }}" method="post" class="mb-3">
                            @csrf
                            <button class="btn btn-warning btn-lg w-100">{{ __('ResumeWork') }}</button>
                        </form>
                    @endif

                    @if ($canAddNote)
                        <form action="{{ route('requests.note', $mr) }}" method="post" class="mb-3">
                            @csrf
                            <label class="form-label" for="progress-note">{{ __('AddNote') }}</label>
                            <textarea id="progress-note" name="note" class="form-control mb-2" rows="3" required placeholder="{{ __('ProgressNotePlaceholder') }}"></textarea>
                            <button class="btn btn-outline-primary w-100">{{ __('AddNote') }}</button>
                        </form>
                    @endif

                    @if ($status === S::Completed && $isRequesterSide)
                        <div class="alert alert-info">{{ __('CompletedAwaitingConfirmation') }}</div>
                        <form action="{{ route('requests.confirm', $mr) }}" method="post" class="d-inline">
                            @csrf
                            <input type="hidden" name="resolved" value="1">
                            <button class="btn btn-success btn-sm mb-2">{{ __('MarkResolved') }}</button>
                        </form>
                        <form action="{{ route('requests.confirm', $mr) }}" method="post" class="d-inline">
                            @csrf
                            <input type="hidden" name="resolved" value="0">
                            <button class="btn btn-danger btn-sm mb-2">{{ __('MarkNotResolved') }}</button>
                        </form>
                    @endif

                    @if ($isCoordinator && in_array($status, [S::Completed, S::Reopened], true))
                        <form action="{{ route('requests.close', $mr) }}" method="post" class="d-inline">
                            @csrf
                            <button class="btn btn-dark btn-sm mb-2" @disabled($releaseBlocksClose) title="{{ $releaseBlocksClose ? __('Error_ReleaseRequired') : '' }}">{{ __('CloseRequest') }}</button>
                        </form>
                        @if ($releaseBlocksClose)
                            <div class="small text-warning-emphasis mb-2">{{ __('Error_ReleaseRequired') }}</div>
                        @endif
                    @endif

                    @if ($canReopen)
                        <form action="{{ route('requests.reopen', $mr) }}" method="post" class="row g-2 mb-2">
                            @csrf
                            <div class="col-auto flex-grow-1"><input name="note" class="form-control form-control-sm" placeholder="{{ __('NoteOptional') }}"></div>
                            <div class="col-auto"><button class="btn btn-outline-danger btn-sm">{{ __('ReopenRequest') }}</button></div>
                        </form>
                    @endif

                    @if ($canCancel)
                        <button type="button" class="btn btn-outline-secondary btn-sm mb-2" data-bs-toggle="collapse" data-bs-target="#cancelForm" aria-expanded="{{ $errors->has('note') ? 'true' : 'false' }}">{{ __('CancelRequest') }}</button>
                        <form action="{{ route('requests.cancel', $mr) }}" method="post" class="collapse {{ $errors->has('note') ? 'show' : '' }} border rounded p-2 mb-2" id="cancelForm">
                            @csrf
                            <label class="form-label small mb-1" for="cancelReason">{{ __('CancelReason') }} <span class="text-danger">*</span></label>
                            <textarea name="note" id="cancelReason" class="form-control form-control-sm mb-2 @error('note') is-invalid @enderror" rows="2" required maxlength="1000" placeholder="{{ __('CancelReasonPlaceholder') }}">{{ old('note') }}</textarea>
                            @error('note')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                            <button class="btn btn-danger btn-sm" onclick="return confirm(@js(__('AreYouSure')))">{{ __('ConfirmCancelRequest') }}</button>
                        </form>
                    @endif
                    @if ($status === S::Cancelled && $user->isAdmin())
                        <form action="{{ route('requests.destroy', $mr) }}" method="post" class="mb-2" onsubmit="return confirm(@js(__('DeleteRequest_Confirm')))">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-outline-danger btn-sm">{{ __('DeleteRequest') }}</button>
                        </form>
                    @endif
                    @if ($status === S::Cancelled && $mr->cancel_reason)
                        <div class="alert alert-secondary py-2 small mb-2">
                            <strong>{{ __('CancelReason') }}:</strong> {{ $mr->cancel_reason }}
                            <div class="text-muted">{{ $mr->cancelledBy?->full_name }} · {{ $fmt($mr->cancelled_at) }}</div>
                        </div>
                    @endif
                </div>
            </div>

            @if ($requiresRelease && ($canRelease || $mr->isReleased()))
                <div class="card mb-3 {{ $mr->isReleased() ? 'border-success' : 'border-warning' }}">
                    <div class="card-header {{ $mr->isReleased() ? 'bg-success text-white' : 'bg-warning' }}"><strong>{{ __('EquipmentRelease') }}</strong> <small>HACCP</small></div>
                    <div class="card-body">
                        @if ($mr->isReleased())
                            <ul class="list-unstyled mb-1">
                                @foreach (\App\Models\MaintenanceRequest::RELEASE_CHECKLIST as $item)
                                    <li>✅ {{ __('Release_'.$item) }}</li>
                                @endforeach
                            </ul>
                            <div class="small text-muted">{{ $mr->releasedBy?->full_name }} — {{ $fmt($mr->released_at) }}</div>
                        @else
                            <p class="small text-muted">{{ __('ReleaseHint') }}</p>
                            <form action="{{ route('requests.release', $mr) }}" method="post">
                                @csrf
                                @foreach (\App\Models\MaintenanceRequest::RELEASE_CHECKLIST as $item)
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="checkbox" name="release[{{ $item }}]" value="1" id="release_{{ $item }}" required>
                                        <label class="form-check-label" for="release_{{ $item }}">{{ __('Release_'.$item) }}</label>
                                    </div>
                                @endforeach
                                <input name="release_notes" class="form-control form-control-sm my-2" maxlength="1000" placeholder="{{ __('NoteOptional') }}" value="{{ old('release_notes') }}">
                                <button class="btn btn-success w-100">{{ __('SignRelease') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            @if ($canDecideFoodSafety)
                <div class="card mb-3 border-danger">
                    <div class="card-header bg-danger text-white"><strong>{{ __('FoodSafetyDecision') }}</strong></div>
                    <div class="card-body">
                        <form action="{{ route('requests.food-safety', $mr) }}" method="post">
                            @csrf
                            <label class="form-label" for="affected_product">{{ __('AffectedProduct') }}</label>
                            <input id="affected_product" name="affected_product" class="form-control mb-2" maxlength="500" value="{{ old('affected_product', $mr->affected_product) }}" placeholder="{{ __('AffectedProductPlaceholder') }}">
                            <label class="form-label" for="food_safety_decision">{{ __('FoodSafetyDecision') }}</label>
                            <textarea id="food_safety_decision" name="food_safety_decision" class="form-control mb-2" rows="3" required maxlength="1000" placeholder="{{ __('FoodSafetyDecisionPlaceholder') }}">{{ old('food_safety_decision', $mr->food_safety_decision) }}</textarea>
                            <button class="btn btn-danger w-100">{{ __('Save') }}</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($canComplete)
                <div class="card mb-3 border-success">
                    <div class="card-header bg-success text-white"><strong>{{ __('MarkComplete') }}</strong></div>
                    <div class="card-body">
                        <form action="{{ route('requests.complete', $mr) }}" method="post" id="completeForm" data-draft-key="cmms.draft.complete.{{ $mr->id }}">
                            <div class="alert alert-info py-2 small d-none justify-content-between align-items-center" id="draftNotice">
                                <span>{{ __('DraftRestored') }}</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="draftDiscard">{{ __('DiscardDraft') }}</button>
                            </div>
                            @csrf
                            @if ($checklist)
                                <h6>{{ __('FillChecklist') }}: {{ $checklist->localized_name }}</h6>
                                @foreach ($checklist->items as $item)
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="checkbox" name="check[{{ $item->id }}]" value="1" id="check_{{ $item->id }}">
                                        <label class="form-check-label" for="check_{{ $item->id }}">{{ $item->localized_text }}</label>
                                        <input class="form-control form-control-sm" name="check_note[{{ $item->id }}]" placeholder="{{ __('NoteOptional') }}">
                                    </div>
                                @endforeach
                                <hr>
                            @endif
                            @if ($faultTypes->isNotEmpty())
                                <div class="mb-2">
                                    <label class="form-label" for="fault_type_id">{{ __('FaultType') }}</label>
                                    <select id="fault_type_id" name="fault_type_id" class="form-select">
                                        <option value="">—</option>
                                        @foreach ($faultTypes as $t)
                                            <option value="{{ $t->id }}" @selected((int) old('fault_type_id', $mr->fault_type_id) === $t->id)>{{ $t->localized_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            @if ($faultCauses->isNotEmpty())
                                <div class="mb-2">
                                    <label class="form-label" for="fault_cause_id">{{ __('FaultCause') }}</label>
                                    <select id="fault_cause_id" name="fault_cause_id" class="form-select">
                                        <option value="">—</option>
                                        @foreach ($faultCauses as $c)
                                            <option value="{{ $c->id }}" @selected((int) old('fault_cause_id') === $c->id)>{{ $c->localized_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div class="mb-2">
                                @if ($mr->activeTeamMembers()->count() > 1)
                                    <fieldset class="mb-3">
                                        <legend class="fs-6">{{ __('ConfirmActualParticipants') }}</legend>
                                        @foreach ($mr->activeTeamMembers() as $member)
                                            <label class="form-check mb-2">
                                                <input class="form-check-input" type="checkbox" name="worked_technician_ids[]" value="{{ $member->user_id }}" @checked(in_array($member->user_id, old('worked_technician_ids', [$mr->assigned_technician_id])))>
                                                <span class="form-check-label">{{ $member->user->full_name }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                @endif
                                @if ($repairActions->isNotEmpty())
                                    <label class="form-label" for="repair_action_id">{{ __('RepairAction') }}</label>
                                    <select id="repair_action_id" name="repair_action_id" class="form-select mb-2">
                                        <option value="">—</option>
                                        @foreach ($repairActions as $action)
                                            <option value="{{ $action->id }}" @selected((int) old('repair_action_id') === $action->id)>{{ $action->localized_name }}</option>
                                        @endforeach
                                    </select>
                                    <textarea id="resolution_notes" name="resolution_notes" class="form-control" rows="2" maxlength="2000" placeholder="{{ __('NoteOptional') }}">{{ old('resolution_notes') }}</textarea>
                                @else
                                    <label class="form-label" for="resolution_notes">{{ __('ResolutionNotes') }}</label>
                                    <textarea id="resolution_notes" name="resolution_notes" class="form-control" rows="3" placeholder="{{ __('CompleteHint') }}">{{ old('resolution_notes') }}</textarea>
                                @endif
                            </div>
                            <details class="mb-3" @if (old('technician_notes') || old('is_temporary_repair') || $errors->has('parts') || $errors->has('permanent_repair_due')) open @endif>
                            <summary class="fw-semibold mb-2">{{ __('MoreDetails') }}</summary>
                            <div class="mb-2">
                                <label class="form-label" for="technician_notes">{{ __('TechnicianNotes') }}</label>
                                <textarea id="technician_notes" name="technician_notes" class="form-control" rows="2">{{ old('technician_notes') }}</textarea>
                            </div>
                            @unless ($user->isTechnician())
                                <div class="mb-2">
                                    <label class="form-label" for="cost_labor">{{ __('CostLabor') }}</label>
                                    <input id="cost_labor" name="cost_labor" type="number" step="0.01" min="0" class="form-control" value="{{ old('cost_labor', 0) }}">
                                </div>
                            @endunless
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="is_temporary_repair" value="1" id="isTemporaryRepair" @checked(old('is_temporary_repair'))>
                                <label class="form-check-label" for="isTemporaryRepair">{{ __('TemporaryRepair') }}</label>
                                <div class="form-text">{{ __('TemporaryRepairHint') }}</div>
                            </div>
                            <div class="mb-2 {{ old('is_temporary_repair') ? '' : 'd-none' }}" id="permanentDueBox">
                                <label class="form-label" for="permanent_repair_due">{{ __('PermanentRepairDue') }}</label>
                                <input id="permanent_repair_due" name="permanent_repair_due" type="date" min="{{ today()->addDay()->toDateString() }}" class="form-control @error('permanent_repair_due') is-invalid @enderror" value="{{ old('permanent_repair_due') }}">
                                @error('permanent_repair_due')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>
                            <label class="form-label">{{ __('SparePartsUsed') }}</label>
                            @if ($mr->equipment?->food_contact)
                                <div class="form-text mb-1">{{ __('FoodGradeOnlyHint') }}</div>
                            @endif
                            <div id="partsContainer">
                                <div class="row g-2 mb-1 part-row">
                                    <div class="col-8">
                                        <input type="hidden" name="parts[0][spare_part_id]" class="part-id">
                                        <input type="text" list="partsList" class="form-control form-control-sm part-search" placeholder="{{ __('SearchPartPlaceholder') }}" autocomplete="off">
                                    </div>
                                    <div class="col-4">
                                        <input name="parts[0][quantity]" type="number" min="0" class="form-control form-control-sm part-qty" placeholder="{{ __('Quantity') }}">
                                    </div>
                                </div>
                            </div>
                            <datalist id="partsList">
                                @foreach ($spareParts as $sp)
                                    @if ($sp->quantity > 0)
                                        <option value="{{ $sp->name }}{{ $sp->part_number ? ' ('.$sp->part_number.')' : '' }} — {{ __('InStock') }}: {{ $sp->quantity }}" data-id="{{ $sp->id }}"></option>
                                    @endif
                                @endforeach
                            </datalist>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="addPart">+ {{ __('AddPart') }}</button>
                            </details>
                            <button type="submit" class="btn btn-success btn-lg w-100">{{ __('MarkComplete') }}</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($user->hasRole(Role::Admin) && in_array($status, [S::Completed, S::Closed], true))
                <div class="card mb-3">
                    <div class="card-header"><strong>{{ __('SetLaborCost') }}</strong></div>
                    <div class="card-body">
                        <form action="{{ route('requests.labor-cost', $mr) }}" method="post" class="d-flex gap-2">
                            @csrf
                            <input name="cost_labor" type="number" step="0.01" min="0" required class="form-control" value="{{ old('cost_labor', number_format((float) $mr->cost_labor, 2, '.', '')) }}" aria-label="{{ __('CostLabor') }}">
                            <button class="btn btn-outline-primary text-nowrap">{{ __('Save') }}</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($status !== S::Cancelled)
                <div class="card mb-3">
                    <div class="card-header"><strong>{{ __('AddComment') }}</strong></div>
                    <div class="card-body">
                        <form action="{{ route('requests.comment', $mr) }}" method="post">
                            @csrf
                            <textarea name="note" class="form-control mb-2" rows="2" required maxlength="1000" placeholder="{{ __('CommentPlaceholder') }}"></textarea>
                            <button class="btn btn-outline-primary">{{ __('AddComment') }}</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header"><strong>{{ __('Timeline') }}</strong></div>
                <ul class="list-group list-group-flush">
                    @foreach ($mr->timeline as $t)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <span>
                                    @if ($t->status_from && $t->status_from === $t->status_to)
                                        <span class="badge bg-light text-dark border">{{ $t->changedBy?->isTechnician() ? __('Note') : __('Comments') }}</span>
                                    @else
                                        @if ($t->status_from)
                                            <x-status-badge :status="$t->status_from" /> <span>→</span>
                                        @endif
                                        <x-status-badge :status="$t->status_to" />
                                    @endif
                                </span>
                                <small class="text-muted">{{ $fmt($t->changed_at) }}</small>
                            </div>
                            <div class="small text-muted">{{ $t->changedBy?->full_name ?? __('System') }}</div>
                            @if ($t->note)
                                <div class="mt-1" style="white-space:pre-line">{{ $t->note }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <x-slot:scripts>
        <script>
            (function () {
                const form = document.getElementById('completeForm');
                if (!form) return;
                const container = document.getElementById('partsContainer');
                const tempToggle = document.getElementById('isTemporaryRepair');
                const dueBox = document.getElementById('permanentDueBox');
                const dueInput = document.getElementById('permanent_repair_due');
                const syncTemporary = () => { dueBox.classList.toggle('d-none', !tempToggle.checked); dueInput.required = tempToggle.checked; };
                tempToggle.addEventListener('change', syncTemporary);
                syncTemporary();

                const options = [...document.querySelectorAll('#partsList option')];

                /* searchable parts: map the typed label back to the spare-part id */
                function wireRow(row) {
                    const search = row.querySelector('.part-search');
                    const id = row.querySelector('.part-id');
                    const sync = () => {
                        const hit = options.find(o => o.value === search.value.trim());
                        id.value = hit ? hit.dataset.id : '';
                        search.classList.toggle('is-invalid', search.value.trim() !== '' && !hit);
                    };
                    search.addEventListener('input', sync);
                    search.addEventListener('change', sync);
                }
                container.querySelectorAll('.part-row').forEach(wireRow);
                let i = container.querySelectorAll('.part-row').length;
                function addRow() {
                    const row = container.querySelector('.part-row').cloneNode(true);
                    row.querySelector('.part-id').name = 'parts[' + i + '][spare_part_id]';
                    row.querySelector('.part-id').value = '';
                    row.querySelector('.part-search').value = '';
                    row.querySelector('.part-search').classList.remove('is-invalid');
                    row.querySelector('.part-qty').name = 'parts[' + i + '][quantity]';
                    row.querySelector('.part-qty').value = '';
                    container.appendChild(row);
                    wireRow(row);
                    i++;
                    return row;
                }
                document.getElementById('addPart').addEventListener('click', addRow);

                /* draft autosave (phone may lock / tab may close mid-form) */
                const key = form.dataset.draftKey;
                const fields = ['fault_type_id', 'fault_cause_id', 'repair_action_id', 'resolution_notes', 'technician_notes', 'cost_labor'];
                const notice = document.getElementById('draftNotice');
                function snapshot() {
                    const d = {};
                    fields.forEach(n => { const el = form.elements[n]; if (el) d[n] = el.value; });
                    d.parts = [...container.querySelectorAll('.part-row')]
                        .map(r => ({ s: r.querySelector('.part-search').value, q: r.querySelector('.part-qty').value }))
                        .filter(p => p.s || p.q);
                    return d;
                }
                function hasContent(d) {
                    return fields.some(n => n !== 'cost_labor' && (d[n] || '') !== '') || (d.cost_labor && d.cost_labor !== '0') || d.parts.length > 0;
                }
                let saveTimer = null;
                form.addEventListener('input', () => {
                    clearTimeout(saveTimer);
                    saveTimer = setTimeout(() => {
                        const d = snapshot();
                        try { hasContent(d) ? localStorage.setItem(key, JSON.stringify(d)) : localStorage.removeItem(key); } catch (e) { /* storage full / disabled */ }
                    }, 300);
                });
                form.addEventListener('submit', () => { try { localStorage.removeItem(key); } catch (e) { /* ignore */ } });
                document.getElementById('draftDiscard').addEventListener('click', () => {
                    try { localStorage.removeItem(key); } catch (e) { /* ignore */ }
                    form.reset();
                    container.querySelectorAll('.part-row:not(:first-child)').forEach(r => r.remove());
                    notice.classList.replace('d-flex', 'd-none');
                });
                try {
                    const saved = JSON.parse(localStorage.getItem(key) || 'null');
                    if (saved && hasContent(saved) && !hasContent(snapshot())) {
                        fields.forEach(n => { const el = form.elements[n]; if (el && saved[n] !== undefined) el.value = saved[n]; });
                        (saved.parts || []).forEach((p, idx) => {
                            const row = idx === 0 ? container.querySelector('.part-row') : addRow();
                            row.querySelector('.part-search').value = p.s || '';
                            row.querySelector('.part-qty').value = p.q || '';
                            row.querySelector('.part-search').dispatchEvent(new Event('change'));
                        });
                        notice.classList.replace('d-none', 'd-flex');
                    }
                } catch (e) { /* corrupt draft */ }
            })();
        </script>
    </x-slot:scripts>
</x-layouts.app>
