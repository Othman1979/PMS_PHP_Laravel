<?php

namespace App\Services\Requests;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait ManagesTeam
{
    public function autoAssign(MaintenanceRequest $request): void
    {
        $chosen = User::query()->assignable()->find((int) Setting::get(Setting::AUTO_ASSIGN_TECHNICIAN));
        $technician = $chosen ?? $this->suggestTechnician($request);
        if ($technician !== null) {
            $this->assign($request, $technician, null, $chosen !== null ? __('AutoAssignedChosenNote') : __('AutoAssignedNote'));
        }
    }

    private function suggestTechnician(MaintenanceRequest $request): ?User
    {
        $category = $request->equipment?->category;

        return User::query()
            ->where('role', Role::Technician)->where('is_active', true)
            ->withCount(['assignedRequests as open_tasks' => fn ($query) => $query->whereIn('status', MaintenanceRequest::IN_HAND)])
            ->get()
            ->sortBy(fn (User $technician) => [$category !== null && $technician->specialty === $category ? 0 : 1, $technician->open_tasks])
            ->first();
    }

    public function assign(MaintenanceRequest $request, User $technician, ?User $by, ?string $note): void
    {
        DB::transaction(function () use ($request, $technician, $by, $note) {
            $current = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
            if (! in_array($current->status, MaintenanceRequest::ASSIGNABLE, true)) {
                throw ValidationException::withMessages(['status' => __('Error_StateChanged')]);
            }
            if ($current->assigned_technician_id !== null && $current->assigned_technician_id !== $technician->id) {
                $current->teamMembers()->updateOrCreate(['user_id' => $current->assigned_technician_id], ['removed_at' => now()]);
            }
            $request->teamMembers()->updateOrCreate(['user_id' => $technician->id], ['removed_at' => null]);
            $request->unsetRelation('teamMembers')->setRelation('assignedTechnician', $technician);
            $request->fill(['assigned_technician_id' => $technician->id, 'assigned_at' => now()]);
            $this->transition($request, RequestStatus::Assigned, $by, $note);
        });
    }

    /** @param  list<int|string>  $technicianIds  people to add; nobody is removed except a replaced lead */
    public function updateTeam(MaintenanceRequest $request, User $by, array $technicianIds, ?int $leadId = null): void
    {
        abort_unless($by->canManage(), 403);

        DB::transaction(function () use ($request, $by, $technicianIds, $leadId) {
            $current = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
            abort_unless($current->assigned_technician_id !== null && $current->isOpen(), 409, __('Error_StateChanged'));

            $ids = array_values(array_unique(array_map(intval(...), $leadId === null ? $technicianIds : [...$technicianIds, $leadId])));
            $technicians = User::query()->whereKey($ids)->assignable()->get();
            if ($technicians->count() !== count($ids)) {
                throw ValidationException::withMessages(['technician_ids' => __('Error_InvalidTechnicians')]);
            }

            $current->teamMembers()->firstOrCreate(['user_id' => $current->assigned_technician_id]);
            $added = $technicians->filter(function (User $technician) use ($current) {
                $member = $current->teamMembers()->updateOrCreate(['user_id' => $technician->id], ['removed_at' => null]);

                return $member->wasRecentlyCreated || $member->wasChanged('removed_at');
            });
            $notes = $added->isEmpty() ? [] : [__('TeamMembersAdded').': '.$added->implode('full_name', ', ')];

            if ($leadId !== null && $leadId !== $current->assigned_technician_id) {
                $lead = $technicians->find($leadId);
                $notes[] = __('LeadTransferred').': '.$current->assignedTechnician->full_name.' → '.$lead->full_name;
                $current->teamMembers()->where('user_id', $current->assigned_technician_id)->update(['removed_at' => now()]);
                $current->setRelation('assignedTechnician', $lead)->assigned_technician_id = $leadId;
            }

            if ($notes !== []) {
                $note = implode(' | ', $notes);
                $this->comment($current->unsetRelation('teamMembers'), $by, $note);
                ActivityLog::record('request_team_updated', $current, $note, $by);
            }
        });
    }

    public function confirmParticipation(MaintenanceRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $current = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
            abort_unless($current->hasTechnician($by), 403);
            abort_unless($current->isOpen(), 409, __('Error_StateChanged'));

            $member = $current->teamMembers()->firstOrCreate(['user_id' => $by->id]);
            if ($member->confirmed_at === null) {
                $member->update(['confirmed_at' => now()]);
                $this->comment($current->unsetRelation('teamMembers'), $by, __('ParticipationConfirmed'));
            }
        });
    }
}
