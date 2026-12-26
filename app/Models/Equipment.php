<?php

namespace App\Models;

use App\Enums\CalibrationStatus;
use App\Enums\EquipmentCategory;
use App\Enums\EquipmentStatus;
use App\Models\Concerns\AnnouncesChanges;
use App\Models\Concerns\Numbered;
use App\Models\Concerns\RemembersRelated;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use stdClass;

#[Fillable([
    'code', 'name', 'category', 'department_id', 'location', 'manufacturer', 'model', 'serial_number',
    'purchase_date', 'vendor', 'purchase_price', 'has_warranty', 'warranty_start', 'warranty_end',
    'warranty_provider', 'warranty_number', 'warranty_document_url', 'status', 'last_maintenance_date',
    'next_maintenance_date', 'manual_file_url', 'photo_url', 'notes',
    'food_contact', 'is_critical', 'ccp_reference', 'hygienic_design', 'is_measuring_device', 'calibration_interval_days',
    'last_calibration_date', 'next_calibration_date', 'calibration_provider', 'calibration_certificate_url',
    'purchase_spec_url', 'conformity_doc_url', 'commissioned_at', 'commissioned_by_id', 'commissioning_notes',
])]
class Equipment extends Model
{
    use AnnouncesChanges, Numbered, RemembersRelated;

    protected $table = 'equipment';

    protected static function numbering(): array
    {
        return ['column' => 'code', 'series' => 'EQ-', 'digits' => 4];
    }

    protected function casts(): array
    {
        return [
            'category' => EquipmentCategory::class,
            'status' => EquipmentStatus::class,
            'purchase_date' => 'date',
            'warranty_start' => 'date',
            'warranty_end' => 'date',
            'last_maintenance_date' => 'date',
            'next_maintenance_date' => 'date',
            'purchase_price' => 'decimal:2',
            'label_printed_at' => 'datetime',
            'has_warranty' => 'boolean',
            'food_contact' => 'boolean',
            'is_critical' => 'boolean',
            'hygienic_design' => 'boolean',
            'is_measuring_device' => 'boolean',
            'calibration_interval_days' => 'integer',
            'last_calibration_date' => 'date',
            'next_calibration_date' => 'date',
            'commissioned_at' => 'datetime',
        ];
    }

    /** @return Collection<int, stdClass> every machine for a picker, as plain rows: thousands of models take too long */
    public static function pickerRows(bool $inServiceOnly = false): Collection
    {
        $departments = Department::remembered()->pluck('localized_name', 'id');

        return self::query()->when($inServiceOnly, fn (Builder $query) => $query->inService())->orderBy('code')
            ->toBase()->get(['id', 'code', 'name', 'department_id'])
            ->each(fn (stdClass $row) => $row->label = $row->name.(isset($departments[$row->department_id]) ? ' · '.$departments[$row->department_id] : ''));
    }

    public function labelWithDepartment(): string
    {
        return $this->department ? $this->name.' · '.$this->department->localized_name : $this->name;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    /** The newest request nobody has closed yet, whoever reported it. */
    public function openRequest(): HasOne
    {
        return $this->hasOne(MaintenanceRequest::class)
            ->ofMany(['id' => 'max'], fn (Builder $query) => $query->open());
    }

    public function pmPlans(): HasMany
    {
        return $this->hasMany(PreventiveMaintenancePlan::class);
    }

    public function calibrations(): HasMany
    {
        return $this->hasMany(EquipmentCalibration::class);
    }

    public function commissionedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'commissioned_by_id');
    }

    public function isFoodSafetyRelevant(): bool
    {
        return $this->food_contact || $this->is_critical || filled($this->ccp_reference);
    }

    public function autoEscalatesFoodSafety(): bool
    {
        return $this->is_critical || filled($this->ccp_reference);
    }

    public function requiresCommissioning(): bool
    {
        return $this->isFoodSafetyRelevant() && $this->commissioned_at === null;
    }

    public function hasCommissioningDocuments(): bool
    {
        return $this->purchase_spec_url !== null && $this->conformity_doc_url !== null;
    }

    public function calibrationStatus(): CalibrationStatus
    {
        if (! $this->is_measuring_device) {
            return CalibrationStatus::NotRequired;
        }
        $due = $this->next_calibration_date;

        return match (true) {
            $due === null => CalibrationStatus::Missing,
            $due->lt(today()) => CalibrationStatus::Expired,
            $due->lte(today()->addDays(30)) => CalibrationStatus::DueSoon,
            default => CalibrationStatus::Valid,
        };
    }

    public function isCalibrationExpired(): bool
    {
        return $this->calibrationStatus() === CalibrationStatus::Expired;
    }

    #[Scope]
    protected function inBranch(Builder $query, ?int $branchId): void
    {
        $query->when($branchId, fn (Builder $q) => $q->whereIn('department_id', Department::query()->withoutEagerLoads()->select('id')->where('branch_id', $branchId)));
    }

    #[Scope]
    protected function inService(Builder $query): void
    {
        $query->where('status', '!=', EquipmentStatus::OutOfService);
    }

    #[Scope]
    protected function measuringDevices(Builder $query): void
    {
        $query->where('is_measuring_device', true);
    }

    #[Scope]
    protected function foodSafetyRelevant(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('food_contact', true)->orWhere('is_critical', true)->orWhereNotNull('ccp_reference'));
    }

    public function isUnderWarranty(): bool
    {
        return $this->has_warranty && $this->warranty_end !== null && $this->warranty_end->endOfDay()->isFuture();
    }
}
