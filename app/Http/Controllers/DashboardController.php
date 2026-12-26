<?php

namespace App\Http\Controllers;

use App\Events\RequestChanged;
use App\Models\Branch;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use App\Models\Setting;
use App\Services\DashboardData;
use App\Services\LiveLists;
use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $branchId = $this->branchId($request);
        $widgets = Setting::dashboardWidgets();

        return view('dashboard.index', [
            'widgets' => $widgets,
            'branches' => Branch::isMulti() ? Branch::choices() : collect(),
            'branchId' => $branchId,
            'branchDepartmentIds' => $branchId ? Department::remembered()->where('branch_id', $branchId)->pluck('id') : null,
            'now' => now()->toIso8601String(),
            ...(new DashboardData($request->user(), $branchId))->sections($widgets),
        ]);
    }

    /**
     * Polled by the dashboard: counters plus the newest changes, oldest first. Times are stored in whole seconds, so the
     * running second is left for the next poll: nothing is missed and nothing is shown twice.
     */
    public function stats(Request $request): JsonResponse
    {
        $since = $this->since($request);
        $data = new DashboardData($request->user(), $this->branchId($request));
        $second = now()->startOfSecond();
        $changes = $data->requests()->with(['equipment', 'department', 'assignedTechnician', 'priority', 'teamMembers.user', 'createdBy'])
            ->where('updated_at', '>', $since)->where('updated_at', '<', $second)
            ->latest('updated_at')->latest('id')->take(20)->get()->reverse()->values()
            ->map(fn (MaintenanceRequest $changed) => RequestChanged::payload($changed, $changed->created_at->gt($since)));

        return response()->json([...$data->counters(), 'changes' => $changes, 'now' => $second->subSecond()->toIso8601String()]);
    }

    /** Polled by every page without WebSockets; the last second is asked for again, as it may still change after this answer. */
    public function changes(Request $request): JsonResponse
    {
        $since = $this->since($request);
        $now = now();
        $list = Input::text($request, 'list');

        return response()->json([
            'ids' => MaintenanceRequest::query()->visibleTo($request->user())->where('updated_at', '>', $since)->limit(50)->pluck('id'),
            'listIds' => LiveLists::isOpenTo($request->user(), $list) ? LiveLists::changedSince($list, $since) : [],
            'now' => $now->subSecond()->toIso8601String(),
        ]);
    }

    private function branchId(Request $request): ?int
    {
        return Branch::isMulti() ? ($request->integer('branch_id') ?: null) : null;
    }

    private function since(Request $request): Carbon
    {
        $request->validate(['since' => ['nullable', 'date']]);

        return $request->date('since')?->setTimezone(config('app.timezone')) ?? now()->subMinute();
    }
}
