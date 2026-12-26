<?php

namespace App\Http\Controllers\Equipment;

use App\Enums\PmStrategy;
use App\Http\Controllers\Controller;
use App\Models\Checklist;
use App\Models\Equipment;
use App\Models\PreventiveMaintenancePlan;
use App\Services\Maintenance\PmGenerator;
use App\Support\Input;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use stdClass;

class PreventiveMaintenanceController extends Controller
{
    public function index(Request $request): View
    {
        $q = Input::text($request, 'q');

        return view('pm.index', [
            'plans' => PreventiveMaintenancePlan::with(['equipment.department', 'checklist'])
                ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->whereAny(['task_description_ar', 'task_description_en'], 'like', "%{$q}%")
                    ->orWhereHas('equipment', fn (Builder $equipment) => $equipment->whereAny(['name', 'code'], 'like', "%{$q}%"))))
                ->orderBy('next_due_date')->orderBy('id')->cursorPaginate(50)->withQueryString(),
            'q' => $q,
        ]);
    }

    public function create(): View
    {
        return $this->form(new PreventiveMaintenancePlan([
            'strategy' => PmStrategy::TimeBased, 'frequency_days' => 30, 'next_due_date' => today()->addDays(30), 'is_active' => true,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        PreventiveMaintenancePlan::create($this->validated($request));

        return $this->done('Saved');
    }

    public function edit(PreventiveMaintenancePlan $plan): View
    {
        return $this->form($plan);
    }

    public function update(Request $request, PreventiveMaintenancePlan $plan): RedirectResponse
    {
        $plan->update($this->validated($request));

        return $this->done('Saved');
    }

    public function destroy(PreventiveMaintenancePlan $plan): RedirectResponse
    {
        $plan->delete();

        return $this->back('Deleted');
    }

    public function markDone(PreventiveMaintenancePlan $plan): RedirectResponse
    {
        $plan->update(['last_executed_date' => today(), 'next_due_date' => today()->addDays($plan->frequency_days)]);
        $plan->equipment->update(['last_maintenance_date' => today()]);

        return $this->back('Saved');
    }

    public function generate(PmGenerator $generator): RedirectResponse
    {
        return $this->done(str_replace('{0}', (string) $generator->generateDue(), __('PmGenerated')));
    }

    private function done(string $message): RedirectResponse
    {
        return redirect()->route('pm.index')->with('ok', __($message));
    }

    /** To the list as it was, with its search. */
    private function back(string $message): RedirectResponse
    {
        return redirect()->back(fallback: route('pm.index'))->with('ok', __($message));
    }

    private function form(PreventiveMaintenancePlan $plan): View
    {
        return view('pm.form', [
            'plan' => $plan,
            'equipment' => Equipment::pickerRows()->mapWithKeys(fn (stdClass $row) => [$row->id => $row->code.' - '.$row->name]),
            'checklists' => Checklist::query()->orderBy('id')->get(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'equipment_id' => ['required', Rule::exists('equipment', 'id')],
            'strategy' => ['required', Rule::enum(PmStrategy::class)],
            'task_description_en' => ['required', 'string', 'max:500'],
            'task_description_ar' => ['required', 'string', 'max:500'],
            'frequency_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'next_due_date' => ['required', 'date'],
            'checklist_id' => ['nullable', Rule::exists('checklists', 'id')],
        ]);

        return [...$data, 'is_active' => $request->boolean('is_active')];
    }
}
