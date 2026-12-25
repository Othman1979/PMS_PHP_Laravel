<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\MaintenanceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('departments.index', [
            'departments' => Department::withCount(['users', 'equipment'])->ordered()->get(),
            'multiBranch' => Branch::isMulti(),
        ]);
    }

    public function create(): View
    {
        return view('departments.form', [
            'department' => new Department(['is_active' => true, 'branch_id' => Branch::query()->ordered()->value('id')]),
            'branches' => Branch::active()->ordered()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Department::create($this->validated($request));

        return redirect()->route('departments.index')->with('ok', 'Saved');
    }

    public function edit(Department $department): View
    {
        return view('departments.form', [
            'department' => $department,
            'branches' => Branch::active()->orWhereKey($department->branch_id)->ordered()->get(),
        ]);
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->validated($request, $department));

        return redirect()->route('departments.index')->with('ok', 'Saved');
    }

    public function destroy(Department $department): RedirectResponse
    {
        $inUse = $department->users()->exists()
            || $department->equipment()->exists()
            || MaintenanceRequest::query()->where('department_id', $department->id)->exists();

        if ($inUse) {
            return redirect()->route('departments.index')->with('err', 'Error_HasRelated');
        }

        $department->delete();

        return redirect()->route('departments.index')->with('ok', 'Deleted');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Department $department = null): array
    {
        $branchId = $request->integer('branch_id') ?: Branch::query()->ordered()->value('id');
        $isFree = Rule::unique('departments')->where('branch_id', $branchId)->ignore($department);
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:100', $isFree],
            'name_ar' => ['required', 'string', 'max:100', $isFree],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);
        $data['branch_id'] = $branchId;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
