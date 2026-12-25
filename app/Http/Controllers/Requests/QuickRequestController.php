<?php

namespace App\Http\Controllers\Requests;

use App\Enums\EquipmentStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\Priority;
use App\Services\Requests\RequestRules;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class QuickRequestController extends Controller
{
    public function __construct(private RequestWorkflow $workflow) {}

    public function find(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $q = is_string($request->query('q')) ? $request->query('q') : '';
        if ($q !== '' && $exact = Equipment::query()->where('code', $q)->first()) {
            return redirect()->route('quick.show', $exact->code);
        }

        $equipment = Equipment::with('department')->where('status', '!=', EquipmentStatus::OutOfService);
        $results = match (true) {
            $q !== '' => $equipment->where(fn ($match) => $match->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%")->orWhere('location', 'like', "%{$q}%"))
                ->orderBy('code')->take(30)->get(),
            $user->department_id !== null => $equipment->where('department_id', $user->department_id)->orderBy('name')->take(50)->get(),
            default => collect(),
        };

        return view('quick.find', [
            'results' => $results,
            'q' => $q,
            'notFound' => false,
            'myRequests' => MaintenanceRequest::with(['equipment', 'assignedTechnician'])
                ->where('created_by_id', $user->id)
                ->whereNotIn('status', RequestStatus::closed())
                ->latest()->take(5)->get(),
        ]);
    }

    public function mine(Request $request): View
    {
        return view('quick.mine', [
            'requests' => MaintenanceRequest::with(['equipment', 'assignedTechnician'])
                ->where('created_by_id', $request->user()->id)
                ->latest()->paginate(20),
        ]);
    }

    public function general(Request $request): View
    {
        $user = $request->user();

        return view('quick.general', [
            'departments' => Department::choices()
                ->when($user->isEmployee() && $user->department_id, fn (Collection $departments) => $departments->where('id', $user->department_id)),
            'defaultDepartment' => $user->department_id,
            'priorities' => Priority::quickOptions(),
            'defaultPriority' => Priority::default(),
        ]);
    }

    public function storeGeneral(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer', RequestRules::active('departments')],
            'location' => ['required', 'string', 'max:255'],
            ...RequestRules::quickEntry(),
        ]);

        return redirect()->route('quick.done', $this->workflow->report($request->user(), null, $data, [$request->file('photo')]));
    }

    public function show(string $code): View
    {
        $equipment = $this->findEquipment($code);
        if ($equipment === null) {
            return view('quick.find', ['results' => collect(), 'q' => $code, 'notFound' => true, 'myRequests' => collect()]);
        }

        return view('quick.show', [
            'equipment' => $equipment,
            'openRequests' => $equipment->maintenanceRequests()->with('assignedTechnician')
                ->whereNotIn('status', RequestStatus::closed())
                ->latest()->take(3)->get(),
            'issues' => array_values(array_filter(array_map('trim', explode('|', __('QuickIssues_'.$equipment->category->value))))),
            'priorities' => Priority::quickOptions(),
            'defaultPriority' => Priority::default(),
            'faultTypes' => FaultType::choices(),
        ]);
    }

    public function store(Request $request, string $code): RedirectResponse
    {
        $equipment = $this->findEquipment($code) ?? abort(404);
        $data = $request->validate(RequestRules::quickEntry());

        return redirect()->route('quick.done', $this->workflow->report($request->user(), $equipment, $data, [$request->file('photo')]));
    }

    public function done(MaintenanceRequest $maintenanceRequest): View
    {
        return view('quick.done', ['mr' => $maintenanceRequest->load('equipment')]);
    }

    private function findEquipment(string $code): ?Equipment
    {
        return Equipment::with('department')->where('code', trim($code))->first();
    }
}
