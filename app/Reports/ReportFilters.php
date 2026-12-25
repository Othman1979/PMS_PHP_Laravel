<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\FaultCause;
use App\Models\FaultType;
use App\Models\MaintenanceRequest;
use App\Models\SparePart;
use App\Models\User;
use App\Support\Input;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ReportFilters
{
    private const RECORDS = [
        'branch_id' => ['Branch', Branch::class, 'localized_name'],
        'department_id' => ['Department', Department::class, 'localized_name'],
        'equipment_id' => ['Equipment', Equipment::class, 'name'],
        'technician_id' => ['Technician', User::class, 'full_name'],
        'fault_type_id' => ['FaultType', FaultType::class, 'localized_name'],
        'fault_cause_id' => ['FaultCause', FaultCause::class, 'localized_name'],
        'spare_part_id' => ['SparePart', SparePart::class, 'name'],
    ];

    /** @param  list<string>  $keys */
    private function __construct(
        private readonly array $keys,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
        public readonly string $state,
        public readonly ?StockMovementType $movementType,
        public readonly ?int $branchId,
        public readonly ?int $departmentId,
        public readonly ?int $equipmentId,
        public readonly ?int $technicianId,
        public readonly ?int $faultTypeId,
        public readonly ?int $faultCauseId,
        public readonly ?int $sparePartId,
    ) {}

    /** @param  list<string>  $keys */
    public static function fromRequest(Request $request, array $keys, ?CarbonImmutable $defaultFrom): self
    {
        if (in_array('department_id', $keys, true) && Branch::isMulti()) {
            $keys[] = 'branch_id';
        }
        $used = fn (string $key) => in_array($key, $keys, true);
        $text = fn (string $key) => $used($key) ? Input::text($request, $key) : '';
        $records = [];
        foreach (array_keys(self::RECORDS) as $key) {
            $records[Str::camel($key)] = (int) $text($key) ?: null;
        }

        return new self(
            $keys,
            $used('from') ? Input::date($request, 'from') ?? $defaultFrom : null,
            $used('to') ? Input::date($request, 'to') ?? CarbonImmutable::today() : null,
            in_array($text('state'), ['open', 'closed'], true) ? $text('state') : '',
            StockMovementType::tryFrom($text('movement_type')),
            ...$records,
        );
    }

    public function has(string $key): bool
    {
        return in_array($key, $this->keys, true);
    }

    /** @return array<string, string|int> the filters as a query string, to carry them across tabs and exports */
    public function toQuery(): array
    {
        $query = ['from' => $this->from?->format('Y-m-d'), 'to' => $this->to?->format('Y-m-d')];
        foreach (array_keys(self::RECORDS) as $key) {
            $query[$key] = $this->{Str::camel($key)};
        }

        return array_filter([...$query, 'state' => $this->state, 'movement_type' => $this->movementType?->value]);
    }

    /** @return array<string, string> label => value of the active filters, for export headers */
    public function describe(): array
    {
        $lines = [__('From') => $this->from?->format('Y-m-d'), __('To') => $this->to?->format('Y-m-d')];
        foreach (self::RECORDS as $key => [$label, $model, $name]) {
            $id = $this->{Str::camel($key)};
            $lines[__($label)] = $id === null ? null : $model::find($id)?->{$name} ?? '-';
        }
        $lines[__('RequestState')] = match ($this->state) {
            'open' => __('Open'),
            'closed' => __('ClosedRequests'),
            default => null,
        };
        $lines[__('MovementType')] = $this->movementType?->label();

        return array_filter($lines, fn (?string $value) => $value !== null);
    }

    /** @return Builder<MaintenanceRequest> */
    public function requests(bool $allEquipment = false): Builder
    {
        return MaintenanceRequest::query()
            ->when($this->from, fn (Builder $q) => $q->where('created_at', '>=', $this->from->startOfDay()))
            ->when($this->to, fn (Builder $q) => $q->where('created_at', '<=', $this->to->endOfDay()))
            ->inBranch($this->branchId)
            ->when($this->departmentId, fn (Builder $q) => $q->where('department_id', $this->departmentId))
            ->when($this->equipmentId && ! $allEquipment, fn (Builder $q) => $q->where('equipment_id', $this->equipmentId))
            ->when($this->technicianId, fn (Builder $q) => $q->where(fn (Builder $team) => $team
                ->where('assigned_technician_id', $this->technicianId)
                ->orWhereHas('teamMembers', fn (Builder $member) => $member->where('user_id', $this->technicianId))))
            ->when($this->faultTypeId, fn (Builder $q) => $q->where('fault_type_id', $this->faultTypeId))
            ->when($this->faultCauseId, fn (Builder $q) => $q->where('fault_cause_id', $this->faultCauseId))
            ->when($this->state !== '', fn (Builder $q) => $q->whereIn('status', RequestStatus::closed(), 'and', $this->state === 'open'));
    }
}
