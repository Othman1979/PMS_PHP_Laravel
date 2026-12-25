<?php

namespace App\Http\Controllers\Api;

use App\Enums\EquipmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\PostponeReason;
use App\Models\Priority;
use App\Models\RepairAction;
use App\Support\Localized;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function configuration(): JsonResponse
    {
        $options = config('reverb.apps.apps.0.options', []);
        $key = config('reverb.apps.apps.0.key');

        return response()->json([
            'pollSeconds' => 15,
            'websocket' => config('broadcasting.default') === 'reverb' && filled($key) ? [
                'key' => $key,
                'host' => $options['host'],
                'port' => (int) $options['port'],
                'scheme' => $options['scheme'] === 'https' ? 'wss' : 'ws',
            ] : null,
        ]);
    }

    public function equipment(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:200']])['q'] ?? null;
        $items = Equipment::with('department')->where('status', '!=', EquipmentStatus::OutOfService)
            ->when($q, fn ($query) => $query->where(fn ($match) => $match
                ->where('code', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")->orWhere('location', 'like', "%{$q}%")),
                fn ($query) => $query->where('department_id', $request->user()->department_id))
            ->with('openRequest')->orderBy('code')->limit(50)->get();

        return response()->json(['items' => $items->map(fn (Equipment $equipment) => [
            'id' => $equipment->id, 'code' => $equipment->code, 'name' => $equipment->name,
            'departmentEn' => Localized::in('en', fn () => $equipment->department?->localized_name),
            'departmentAr' => Localized::in('ar', fn () => $equipment->department?->localized_name),
            'location' => $equipment->location, 'category' => $equipment->category->value,
            'serial' => $equipment->serial_number, 'autoEscalates' => $equipment->autoEscalatesFoodSafety(),
            'openRequest' => $equipment->openRequest === null ? null : [
                'number' => $equipment->openRequest->request_number, 'status' => $equipment->openRequest->status->value,
            ],
        ])]);
    }

    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        $names = ['id', 'name_en as en', 'name_ar as ar'];

        return response()->json([
            'priorities' => Priority::quickOptions()->map(fn (Priority $priority) => ['id' => $priority->id, 'en' => $priority->name_en, 'ar' => $priority->name_ar]),
            'defaultPriorityId' => Priority::default()->id,
            'defaultDepartmentId' => $user->department_id,
            'departments' => Department::active()->ordered()
                ->when($user->isEmployee() && $user->department_id, fn ($query) => $query->whereKey($user->department_id))->get()
                ->map(fn (Department $department) => [
                    'id' => $department->id,
                    'en' => Localized::in('en', fn () => $department->localized_name),
                    'ar' => Localized::in('ar', fn () => $department->localized_name),
                    'branch' => null,
                ]),
            'faultTypes' => FaultType::active()->ordered()->get($names),
            'faultCauses' => FaultCause::active()->ordered()->get($names),
            'repairActions' => RepairAction::active()->ordered()->get($names),
            'postponeReasons' => PostponeReason::active()->ordered()->get($names),
        ]);
    }
}
