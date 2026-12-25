<?php

namespace App\Http\Controllers\Requests;

use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\PostponeReason;
use App\Models\Priority;
use App\Models\RepairAction;
use App\Models\SparePart;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\Requests\RequestRules;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RequestController extends Controller
{
    public function __construct(private RequestWorkflow $workflow) {}

    public function create(Request $request): View
    {
        return view('requests.create', [
            'departments' => Department::active()->get(),
            'equipment' => Equipment::query()->with('department')->where('status', '!=', EquipmentStatus::OutOfService)->orderBy('code')->get(),
            'selectedEquipment' => $request->integer('equipment_id') ?: null,
            'defaultDepartment' => $request->user()->department_id,
            'priorities' => Priority::active()->ordered()->get(),
            'defaultPriority' => Priority::default(),
            'faultTypes' => FaultType::active()->ordered()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'department_id' => ['required', RequestRules::active('departments')],
            'equipment_id' => ['nullable', 'exists:equipment,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'priority_id' => ['required', RequestRules::active('priorities')],
            'fault_type_id' => ['nullable', RequestRules::active('fault_types')],
            'food_safety_impact' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => FileUploadService::rules(),
        ]);
        $equipment = isset($data['equipment_id']) ? Equipment::find($data['equipment_id']) : null;
        $maintenanceRequest = $this->workflow->report($request->user(), $equipment, $data, $request->file('files', []));

        return redirect()->route('requests.show', $maintenanceRequest)->with('ok', 'Saved');
    }

    public function show(Request $request, MaintenanceRequest $maintenanceRequest): View
    {
        $user = $request->user();
        $maintenanceRequest->load([
            'equipment', 'department', 'createdBy', 'assignedTechnician', 'attachments', 'priority', 'faultType', 'faultCause', 'postponeReason', 'repairAction',
            'timeline' => fn ($query) => $query->with('changedBy')->orderBy('changed_at')->orderBy('id'),
            'teamMembers.user', 'partsUsed.sparePart', 'checklistResults.checklistItem',
            'releasedBy', 'cancelledBy', 'followUpOf', 'followUps' => fn ($query) => $query->latest(),
        ]);

        $status = $maintenanceRequest->status;
        $assignable = in_array($status, MaintenanceRequest::ASSIGNABLE, true)
            || ($maintenanceRequest->assigned_technician_id !== null && $maintenanceRequest->isOpen());
        $technicians = $assignable && $user->canManage() ? $this->technicians($maintenanceRequest) : collect();
        $category = $maintenanceRequest->equipment?->category;

        $isLead = $maintenanceRequest->isLeadTechnician($user);
        $completing = $isLead && in_array($status, MaintenanceRequest::COMPLETABLE, true);
        $options = fn (string $lookup, bool $shown): Collection => $shown ? $lookup::query()->active()->ordered()->get() : collect();

        return view('requests.show', [
            'mr' => $maintenanceRequest,
            'user' => $user,
            'technicians' => $technicians,
            'suggested' => $technicians->first(fn (User $technician) => $category !== null && $technician->specialty === $category),
            'spareParts' => $completing ? SparePart::query()
                ->when($maintenanceRequest->equipment?->food_contact, fn ($query) => $query->where('is_food_grade', true))
                ->orderBy('name')->get() : collect(),
            'checklist' => $completing ? $maintenanceRequest->plan?->checklist : null,
            'faultTypes' => $options(FaultType::class, $completing),
            'faultCauses' => $options(FaultCause::class, $completing),
            'repairActions' => $options(RepairAction::class, $completing),
            'postponeReasons' => $options(PostponeReason::class, $isLead && $status === RequestStatus::InProgress),
        ]);
    }

    /** @return Collection<int, User> those who know this kind of equipment first */
    private function technicians(MaintenanceRequest $maintenanceRequest): Collection
    {
        $category = $maintenanceRequest->equipment?->category;

        return User::query()->assignable()->orderBy('full_name')->get()
            ->sortByDesc(fn (User $technician) => $category !== null && $technician->specialty === $category)->values();
    }

    public function edit(MaintenanceRequest $maintenanceRequest): View
    {
        $options = fn (string $model, ?int $current): Collection => $model::query()->active()->orWhereKey($current)->ordered()->get();

        return view('requests.edit', [
            'mr' => $maintenanceRequest,
            'departments' => Department::active()->orWhereKey($maintenanceRequest->department_id)->get(),
            'equipment' => Equipment::query()->with('department')->orderBy('code')->get(),
            'statuses' => RequestStatus::cases(),
            'priorities' => $options(Priority::class, $maintenanceRequest->priority_id),
            'faultTypes' => $options(FaultType::class, $maintenanceRequest->fault_type_id),
            'faultCauses' => $options(FaultCause::class, $maintenanceRequest->fault_cause_id),
            'repairActions' => $options(RepairAction::class, $maintenanceRequest->repair_action_id),
            'postponeReasons' => $options(PostponeReason::class, $maintenanceRequest->postpone_reason_id),
        ]);
    }

    public function update(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(RequestStatus::class)],
            'department_id' => ['required', 'exists:departments,id'],
            'equipment_id' => ['nullable', 'exists:equipment,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'priority_id' => ['required', 'exists:priorities,id'],
            'fault_type_id' => ['nullable', 'exists:fault_types,id'],
            'fault_cause_id' => ['nullable', 'exists:fault_causes,id'],
            'repair_action_id' => ['nullable', 'exists:repair_actions,id'],
            'postpone_reason_id' => ['nullable', 'exists:postpone_reasons,id'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
            'technician_notes' => ['nullable', 'string', 'max:2000'],
            'loaded_at' => ['required', 'string'],
        ]);
        if ($maintenanceRequest->updated_at?->format('Y-m-d H:i:s') !== $data['loaded_at']) {
            return redirect()->route('requests.edit', $maintenanceRequest)->withErrors(['loaded_at' => __('Error_StateChanged')]);
        }

        $equipment = isset($data['equipment_id']) ? Equipment::find($data['equipment_id']) : null;
        $changed = $this->workflow->correct($maintenanceRequest, [
            ...array_diff_key($data, ['status' => 1, 'loaded_at' => 1]),
            'department_id' => $equipment?->department_id ?? (int) $data['department_id'],
            'description' => trim($data['description']),
            'food_safety_impact' => $request->boolean('food_safety_impact'),
        ], RequestStatus::from($data['status']), $request->user());

        $redirect = redirect()->route('requests.show', $maintenanceRequest);

        return $changed ? $redirect->with('ok', __('Saved')) : $redirect;
    }

    public function destroy(MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $files = $maintenanceRequest->attachments()->pluck('file_url');
        $error = DB::transaction(function () use ($maintenanceRequest): ?string {
            $locked = MaintenanceRequest::query()->lockForUpdate()->findOrFail($maintenanceRequest->id);
            $error = match (true) {
                $locked->status !== RequestStatus::Cancelled => 'Error_DeleteOnlyCancelled',
                $locked->partsUsed()->exists() => 'Error_RequestHasParts',
                $locked->hasOpenFollowUp() => 'Error_RequestHasOpenFollowUp',
                default => null,
            };
            if ($error === null) {
                $locked->delete();
                ActivityLog::record('request_deleted', null, $locked->request_number);
            }

            return $error;
        });

        if ($error !== null) {
            return redirect()->route('requests.show', $maintenanceRequest)->with('err', __($error));
        }

        File::delete($files->filter(fn (string $url) => str_starts_with($url, '/uploads/'))->map(fn (string $url) => public_path(ltrim($url, '/')))->all());
        File::deleteDirectory(public_path('uploads/requests/'.$maintenanceRequest->id));

        return redirect()->route('requests.index')->with('ok', __('RequestDeleted'));
    }
}
