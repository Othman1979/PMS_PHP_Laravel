<?php

namespace App\Http\Controllers\Api;

use App\Enums\DepartmentConfirmation;
use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Events\RequestChanged;
use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\MaintenanceRequest;
use App\Models\SparePart;
use App\Services\FileUploadService;
use App\Services\Requests\RequestRules;
use App\Services\RequestWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RequestsController extends Controller
{
    private const CARD_RELATIONS = ['equipment', 'department', 'priority', 'assignedTechnician', 'createdBy', 'teamMembers.user'];

    public function __construct(private RequestWorkflow $workflow) {}

    public function tasks(Request $request): JsonResponse
    {
        $tasks = MaintenanceRequest::query()->openTasksOf($request->user())->get();
        $done = MaintenanceRequest::query()->lastDoneBy($request->user())->get();
        $tasks->concat($done)->load(self::CARD_RELATIONS);

        return response()->json(['tasks' => $tasks->map($this->card(...)), 'done' => $done->map($this->card(...))]);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(['items' => MaintenanceRequest::with(self::CARD_RELATIONS)
            ->where('created_by_id', $request->user()->id)->latest('id')->take(25)->get()->map($this->card(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'equipment_id' => ['nullable', 'integer', Rule::exists('equipment', 'id')->whereNot('status', EquipmentStatus::OutOfService->value)],
            'department_id' => ['required_without:equipment_id', 'nullable', 'integer', RequestRules::active('departments')],
            'location' => ['required_without:equipment_id', 'nullable', 'string', 'max:255'],
            ...RequestRules::quickEntry(),
        ]);
        $equipment = isset($data['equipment_id']) ? Equipment::findOrFail($data['equipment_id']) : null;

        return response()->json(['request' => $this->card($this->workflow->report($request->user(), $equipment, $data, [$request->file('photo')]))], 201);
    }

    public function show(Request $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $mr = $maintenanceRequest->load(['timeline.changedBy', 'attachments', 'plan.checklist.items', 'partsUsed.sparePart', 'postponeReason', 'repairAction']);
        $user = $request->user();
        $isLead = $mr->isLeadTechnician($user);

        return response()->json(['request' => $this->card($mr) + [
            'costLabor' => $mr->cost_labor,
            'costParts' => $mr->cost_parts,
            'resolution' => $mr->resolution_notes,
            'repairAction' => $mr->repairAction?->localized_name,
            'postponeReason' => $mr->status === RequestStatus::WaitingParts ? $mr->postponeReason?->localized_name : null,
            'phone' => $mr->createdBy?->phone,
            'canManageWorkflow' => $isLead,
            'timeline' => $mr->timeline->sortByDesc('id')->values()->map(fn ($entry) => [
                'status' => $entry->status_to->value, 'note' => $entry->note,
                'by' => $entry->changedBy?->full_name, 'at' => $entry->changed_at->format('Y-m-d H:i'),
            ]),
            'attachments' => $mr->attachments->map(fn ($file) => ['name' => $file->file_name, 'url' => FileUploadService::signedUrl($file->file_url)]),
            'checklist' => $mr->plan?->checklist?->items->map(fn ($item) => ['id' => $item->id, 'en' => $item->text_en, 'ar' => $item->text_ar]) ?? [],
            'partsUsed' => $mr->partsUsed->map(fn ($line) => [
                'name' => $line->sparePart?->name, 'quantity' => $line->quantity, 'unitCost' => $line->unit_cost_at_use,
            ]),
            'spareParts' => $isLead && $user->isTechnician() && $mr->isOpen() ? SparePart::query()->where('quantity', '>', 0)
                ->when($mr->equipment?->food_contact, fn ($query) => $query->where('is_food_grade', true))
                ->orderBy('name')->get(['id', 'name', 'part_number', 'quantity', 'unit_cost']) : [],
        ]]);
    }

    public function action(Request $request, MaintenanceRequest $maintenanceRequest, string $action): JsonResponse
    {
        DB::transaction(function () use ($request, $maintenanceRequest, $action) {
            $mr = $this->lockForLead($request, $maintenanceRequest);
            $data = $request->validate($action === 'wait-parts' ? RequestRules::postpone() : ['note' => ['nullable', 'string', 'max:1000']]);
            $done = $this->workflow->step($mr, $action, $request->user(), $data['note'] ?? null, $data['postpone_reason_id'] ?? null);
            abort_unless($done, 409, __('Error_StateChanged'));
        });

        return $this->show($request, $maintenanceRequest->fresh());
    }

    public function comment(Request $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        abort_if($maintenanceRequest->status === RequestStatus::Cancelled, 409, __('Error_StateChanged'));
        $this->workflow->comment($maintenanceRequest, $request->user(), $data['note']);

        return $this->show($request, $maintenanceRequest->fresh());
    }

    public function participate(Request $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $this->workflow->confirmParticipation($maintenanceRequest, $request->user());

        return $this->show($request, $maintenanceRequest->fresh());
    }

    public function complete(Request $request, MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        DB::transaction(function () use ($request, $maintenanceRequest) {
            $mr = $this->lockForLead($request, $maintenanceRequest);
            abort_unless(in_array($mr->status, MaintenanceRequest::COMPLETABLE, true), 409, __('Error_StateChanged'));
            $this->workflow->completeFromForm($mr, $request->user(), $request->validate([
                ...RequestRules::completion(),
                'parts' => ['nullable', 'array', 'max:100'],
                'parts.*.spare_part_id' => ['required', 'integer', 'exists:spare_parts,id', 'distinct'],
                'parts.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            ]));
        });

        return $this->show($request, $maintenanceRequest->fresh());
    }

    private function lockForLead(Request $request, MaintenanceRequest $maintenanceRequest): MaintenanceRequest
    {
        $mr = MaintenanceRequest::query()->lockForUpdate()->findOrFail($maintenanceRequest->id);
        abort_unless($mr->isLeadTechnician($request->user()), 403);

        return $mr;
    }

    /** @return array<string, mixed> the live-update fields plus what the phone's cards need */
    private function card(MaintenanceRequest $mr): array
    {
        return RequestChanged::payload($mr) + [
            'priorityCode' => $mr->priority?->code,
            'priorityColor' => $mr->priority?->color,
            'descriptionFull' => $mr->description,
            'equipmentCode' => $mr->equipment?->code,
            'equipmentId' => $mr->equipment_id,
            'autoEscalates' => $mr->equipment?->autoEscalatesFoodSafety() ?? false,
            'equipmentCategory' => $mr->equipment?->category->value,
            'equipmentLocation' => $mr->equipment?->location ?? $mr->location,
            'equipmentSerial' => $mr->equipment?->serial_number,
            'assignedAgo' => $mr->assigned_at?->diffForHumans(),
            'createdAgo' => $mr->created_at?->diffForHumans(),
            'completedAt' => $mr->completed_at?->format('Y-m-d H:i'),
            'isReopened' => $mr->status === RequestStatus::Assigned && $mr->department_confirmation === DepartmentConfirmation::NotResolved,
        ];
    }
}
