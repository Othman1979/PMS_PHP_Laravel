<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\SparePart;
use App\Models\User;
use App\Reports\Column;
use App\Reports\Export\PdfExporter;
use App\Reports\Export\XlsxExporter;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use App\Reports\SummaryReport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function show(Request $request, string $report = ReportRegistry::DEFAULT): View
    {
        $report = ReportRegistry::resolve($report);
        $filters = ReportFilters::fromRequest($request, $report->filterKeys(), $report->defaultFrom());
        $data = [
            'report' => $report,
            'reports' => ReportRegistry::all(),
            'filters' => $filters,
            'query' => $filters->toQuery(),
            ...$this->lookups($filters),
        ];

        if ($report instanceof SummaryReport) {
            return view('reports.summary', $data + $report->build($filters));
        }

        return view('reports.show', $data + [
            'columns' => array_map(fn (Column $column) => $column->toArray(), $report->columns()),
            'rows' => $report->rows($filters),
        ]);
    }

    public function export(Request $request, string $report, string $format): Response
    {
        $report = ReportRegistry::resolve($report);
        $filters = ReportFilters::fromRequest($request, $report->filterKeys(), $report->defaultFrom());

        return app($format === 'pdf' ? PdfExporter::class : XlsxExporter::class)->response($report, $filters);
    }

    /** @return array<string, mixed> */
    private function lookups(ReportFilters $filters): array
    {
        return [
            'equipmentList' => $filters->has('equipment_id') ? $this->equipmentOptions() : [],
            'branches' => $filters->has('branch_id') ? Branch::active()->ordered()->get() : collect(),
            'departments' => $filters->has('department_id') ? Department::active()->ordered()->get() : collect(),
            'technicians' => $filters->has('technician_id') ? User::query()->assignable()->orderBy('full_name')->pluck('full_name', 'id') : [],
            'faultTypes' => $filters->has('fault_type_id') ? FaultType::query()->ordered()->get() : collect(),
            'faultCauses' => $filters->has('fault_cause_id') ? FaultCause::query()->ordered()->get() : collect(),
            'spareParts' => $filters->has('spare_part_id') ? SparePart::query()->orderBy('name')->pluck('name', 'id') : [],
            'movementTypes' => $filters->has('movement_type') ? StockMovementType::cases() : [],
        ];
    }

    /** @return array<int, string> id => text of all equipment, from plain rows: every report shows this list */
    private function equipmentOptions(): array
    {
        $departments = Department::query()->get()->pluck('localized_name', 'id');

        return Equipment::query()->toBase()->orderBy('code')->get(['id', 'code', 'name', 'department_id'])
            ->mapWithKeys(fn (stdClass $e) => [$e->id => $e->code.' — '.$e->name.' · '.$departments[$e->department_id]])
            ->all();
    }
}
