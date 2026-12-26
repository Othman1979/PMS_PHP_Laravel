<?php

namespace App\Reports;

use App\Models\Equipment;
use App\Models\EquipmentCalibration;
use App\Support\RowLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CalibrationReport extends Report
{
    protected array $filters = ['from', 'to', 'department_id', 'equipment_id'];

    protected bool $allTime = true;

    protected ?string $group = 'equipment';

    public function columns(): array
    {
        return [
            Column::date('date', __('CalibrationDate')),
            Column::link('equipment', __('Equipment'), 'url'),
            Column::text('department', __('Department'), groupable: true),
            Column::badge('result', __('Result'), 'result_class', groupable: true),
            Column::text('provider', __('CalibrationProvider'), groupable: true),
            Column::date('next_due', __('NextCalibration')),
            Column::badge('current', __('CurrentStatus'), 'current_class', groupable: true),
            Column::link('certificate', __('CalibrationCertificate'), 'certificate_url'),
            Column::text('recorded_by', __('User'), visible: false),
            Column::text('notes', __('Note'), visible: false),
        ];
    }

    public function rows(ReportFilters $filters): Collection
    {
        $devices = Equipment::query()->measuringDevices()
            ->with('department')
            ->inBranch($filters->branchId)
            ->when($filters->departmentId, fn (Builder $q) => $q->where('department_id', $filters->departmentId))
            ->when($filters->equipmentId, fn (Builder $q) => $q->whereKey($filters->equipmentId))
            ->get()->keyBy('id');

        $records = EquipmentCalibration::query()
            ->with('recordedBy')
            ->whereIn('equipment_id', $devices->keys())
            ->when($filters->from, fn (Builder $q) => $q->where('calibrated_at', '>=', $filters->from->startOfDay()))
            ->when($filters->to, fn (Builder $q) => $q->where('calibrated_at', '<=', $filters->to->endOfDay()))
            ->orderByDesc('calibrated_at')->orderByDesc('id')
            ->get();

        $link = RowLinks::to('equipment.show');
        $shared = $devices->map(fn (Equipment $e) => $this->device($e, $link($e->id)));
        $rows = $records->map(fn (EquipmentCalibration $c) => $this->row($devices[$c->equipment_id], $c) + $shared[$c->equipment_id]);

        $neverCalibrated = $devices->diffKeys($records->keyBy('equipment_id'))->whereNull('last_calibration_date')
            ->map(fn (Equipment $e) => $this->row($e, null) + $shared[$e->id]);

        return $rows->concat($neverCalibrated)->values();
    }

    /** @return array<string, mixed> what every calibration of the device repeats */
    private function device(Equipment $e, string $url): array
    {
        $status = $e->calibrationStatus();

        return [
            'equipment' => $e->code.' - '.$e->name,
            'url' => $url,
            'department' => $e->department?->localized_name ?? '-',
            'current' => $status->label(),
            'current_class' => $status->badge(),
        ];
    }

    /** @return array<string, mixed> */
    private function row(Equipment $e, ?EquipmentCalibration $c): array
    {
        return [
            'date' => $c?->calibrated_at->format('Y-m-d'),
            'result' => $c?->result->label() ?? __('Calibration_Missing'),
            'result_class' => $c?->result->badge() ?? 'bg-warning text-dark',
            'provider' => $c?->provider ?? '-',
            'next_due' => ($c?->next_due_date ?? $e->next_calibration_date)?->format('Y-m-d'),
            'certificate' => $c?->certificate_number ?? ($c?->certificate_url ? __('ViewDocument') : null),
            'certificate_url' => $c?->certificate_url,
            'recorded_by' => $c?->recordedBy?->full_name ?? '-',
            'notes' => $c?->notes ?? '',
        ];
    }
}
