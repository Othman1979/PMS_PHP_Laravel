@php use App\Enums\RequestStatus as S; @endphp
<x-card :title="__('RequestDetails')" class="mb-3">
    <div class="table-responsive">
        <table class="table mb-0">
            <tr><th style="width:35%">{{ __('Description') }}</th><td style="white-space:pre-line">{{ $mr->description }}</td></tr>
            <tr><th>{{ __('Department') }}</th><td>{{ $mr->department?->localized_name }}</td></tr>
            <tr>
                <th>{{ __('Equipment') }}</th>
                <td>
                    @if ($mr->equipment)
                        @can(\App\Enums\Permission::EquipmentView)
                            <a href="{{ route('equipment.show', $mr->equipment) }}">{{ $mr->equipment->name }}</a>
                        @else
                            {{ $mr->equipment->name }}
                        @endcan
                        {{ $mr->equipment->status->toBadge() }}
                        @include('equipment._food-safety-badges', ['equipment' => $mr->equipment])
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
            <tr><th>{{ __('CreatedAt') }}</th><td>{{ $fmt($mr->created_at) }} <span class="text-muted small">({{ $elapsed($mr->created_at) }})</span></td></tr>
            @if ($mr->due_at)
                <tr><th>{{ __('DueAt') }}</th><td @class(['text-danger fw-semibold' => $mr->isOverdue()])>{{ $fmt($mr->due_at) }} <x-due-badge :request="$mr" /></td></tr>
            @endif
            <tr><th>{{ __('LeadTechnician') }}</th><td>{{ $mr->assignedTechnician?->full_name ?? '-' }} {{ $fmt($mr->assigned_at) }}</td></tr>
            @if ($team->count() > 1)
                <tr>
                    <th>{{ __('RequestTeam') }}</th>
                    <td>
                        @foreach ($team as $member)
                            <div class="mb-2">
                                <strong>{{ $member->user->full_name }}</strong>
                                — {{ $member->user_id === $mr->assigned_technician_id ? __('LeadTechnician') : __('Participant') }}
                                @if ($member->user->specialtyLabel())<span class="text-muted"> · {{ $member->user->specialtyLabel() }}</span>@endif
                                <div class="small text-muted">{{ $member->confirmed_at ? __('ParticipationConfirmed').' · '.$fmt($member->confirmed_at) : __('AwaitingParticipation') }}</div>
                                @if ($member->worked_at)<div class="small text-success">{{ __('ActualParticipant') }}</div>@endif
                            </div>
                        @endforeach
                    </td>
                </tr>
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
            @if ($mr->requiresRelease())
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
</x-card>
