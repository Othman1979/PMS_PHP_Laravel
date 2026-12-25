<?php

namespace App\Services\Requests;

use App\Enums\DepartmentConfirmation;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Events\RequestChanged;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\WebPushService;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class RequestNotifier
{
    public function __construct(private WebPushService $push) {}

    public function created(MaintenanceRequest $request, ?User $by): void
    {
        RequestChanged::dispatch($request, true);

        $people = $this->involved($request, $by?->id);
        $this->send($request, $people->filter(fn (User $user) => $user->hasRole(Role::Admin, Role::Coordinator)), 'Push_NewRequestTitle', withPriority: true);
        if ($request->food_safety_impact) {
            $this->send($request, $people->filter(fn (User $user) => $user->isFoodSafety()), 'Push_FoodSafetyTitle', withPriority: true);
        }
    }

    public function overdue(MaintenanceRequest $request): void
    {
        RequestChanged::dispatch($request);

        $technicians = $request->technicianIds();
        $people = $this->involved($request)->filter(fn (User $user) => $user->hasRole(Role::Admin, Role::Coordinator) || in_array($user->id, $technicians, true));
        $this->send($request, $people, 'Push_OverdueTitle', withPriority: true);
    }

    public function repairedTemporarily(MaintenanceRequest $request, User $by): void
    {
        $people = $this->involved($request, $by->id)->filter(fn (User $user) => $user->hasRole(Role::Admin, Role::Coordinator, Role::FoodSafety));
        $this->send($request, $people, 'Push_TemporaryRepairTitle',
            fn (): string => str_replace('{0}', $request->permanent_repair_due->toDateString(), __('TemporaryRepairNote')));
    }

    public function changed(MaintenanceRequest $request, RequestStatus $from, RequestStatus $to, ?User $by, ?string $note): void
    {
        RequestChanged::dispatch($request, false, $from === $to ? null : $from);

        $technicianIds = $request->technicianIds();
        $people = $this->involved($request, $by?->id);
        $staff = $people->filter(fn (User $user) => $user->hasRole(Role::Admin, Role::Coordinator) || ($request->food_safety_impact && $user->isFoodSafety()));
        $technicians = $people->filter(fn (User $user) => in_array($user->id, $technicianIds, true));
        $requesterSide = $people->filter(fn (User $user) => $user->id === $request->created_by_id
            || ($user->role === Role::DepartmentManager && $user->department_id === $request->department_id));

        if ($from === $to) {
            $this->send($request, $staff->merge($technicians)->merge($requesterSide), $by?->isTechnician() ? 'Push_NoteAddedTitle' : 'Push_CommentTitle',
                $by !== null ? $by->full_name.': '.$note : $note);

            return;
        }

        match ($to) {
            RequestStatus::Assigned => [
                /* The note of an automatic assignment says nothing about the fault. */
                $this->send($request, $technicians, 'Push_AssignedTitle', $by === null ? null : $note),
                $this->send($request, $staff, 'Push_AssignedStaffTitle', $by === null ? null : $note, withTechnician: true),
                $this->send($request, $requesterSide, 'Push_RequesterAssignedTitle', withTechnician: true),
            ],
            RequestStatus::Accepted => $this->send($request, $staff, 'Push_AcceptedTitle', $note, withTechnician: true),
            RequestStatus::InProgress => $this->send($request, $staff->merge($requesterSide), 'Push_StartedTitle', $note, withTechnician: true),
            RequestStatus::WaitingParts => $this->send($request, $staff, 'Push_WaitingPartsTitle', $note, withTechnician: true),
            RequestStatus::Completed => [
                $this->send($request, $staff, 'Push_CompletedTitle', $note, withTechnician: true),
                $this->send($request, $requesterSide, 'Push_ConfirmTitle', $note),
            ],
            RequestStatus::Closed => $this->send($request, $technicians->merge($requesterSide), 'Push_ClosedTitle', $note),
            RequestStatus::Reopened => $this->send($request, $technicians->merge($staff),
                $request->department_confirmation === DepartmentConfirmation::NotResolved ? 'Push_NotResolvedTitle' : 'Push_ReopenedTitle', $note),
            RequestStatus::Cancelled => $this->send($request, $technicians->merge($staff)->merge($requesterSide), 'Push_CancelledTitle', $note),
            default => null,
        };
    }

    /** @return Collection<int, User> everyone who may need to hear about the request, except the person who acted */
    private function involved(MaintenanceRequest $request, ?int $exceptId = null): Collection
    {
        return User::query()->where('is_active', true)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->where(fn ($query) => $query
                ->whereIn('role', [Role::Admin, Role::Coordinator, Role::FoodSafety])
                ->orWhereIn('id', [$request->created_by_id, ...$request->technicianIds()])
                ->orWhere(fn ($manager) => $manager->where('role', Role::DepartmentManager)->where('department_id', $request->department_id)))
            ->get(['id', 'role', 'department_id', 'locale']);
    }

    /**
     * @param  Collection<int, User>  $people
     * @param  Closure(): string|string|null  $note  a closure is written in the language of each person
     */
    private function send(MaintenanceRequest $request, Collection $people, string $titleKey, Closure|string|null $note = null, bool $withTechnician = false, bool $withPriority = false): void
    {
        $this->push->sendTo($people, function () use ($request, $titleKey, $note, $withTechnician, $withPriority): array {
            $title = __($titleKey).' '.$request->request_number;
            if ($withPriority && ! $request->priority->is_default) {
                $title = $request->priority->label().' — '.$title;
            }

            return [$title, implode('', [
                $withTechnician && $request->assignedTechnician !== null ? $request->assignedTechnician->full_name.' | ' : '',
                filled($what = $request->equipment?->name ?? $request->department?->localized_name) ? $what.' — ' : '',
                Str::limit(filled($text = value($note)) ? trim($text) : $request->description, 120),
            ])];
        }, route('requests.show', $request, false), 'request-'.$request->id);
    }
}
