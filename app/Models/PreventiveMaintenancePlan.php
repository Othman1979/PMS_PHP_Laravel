<?php

namespace App\Models;

use App\Enums\PmStrategy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'equipment_id', 'strategy', 'frequency_days', 'task_description_en', 'task_description_ar',
    'checklist_id', 'last_executed_date', 'next_due_date', 'is_active',
])]
class PreventiveMaintenancePlan extends Model
{
    protected function casts(): array
    {
        return [
            'strategy' => PmStrategy::class,
            'last_executed_date' => 'date',
            'next_due_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $plan) => $plan->updateEquipmentDate());
        static::deleted(fn (self $plan) => $plan->updateEquipmentDate());
    }

    private function updateEquipmentDate(): void
    {
        $ids = array_filter([$this->equipment_id, $this->getOriginal('equipment_id')]);
        Equipment::query()->whereKey($ids)->update([
            'next_maintenance_date' => self::query()->selectRaw('min(next_due_date)')->whereColumn('equipment_id', 'equipment.id')->where('is_active', true),
        ]);
        Equipment::announceChanges($ids);
    }

    #[Scope]
    protected function due(Builder $query): void
    {
        $query->where('is_active', true)->whereDate('next_due_date', '<=', today())
            ->whereHas('equipment', fn (Builder $equipment) => $equipment->inService());
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(Checklist::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    public function getLocalizedTaskAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->task_description_ar : $this->task_description_en;
    }

    public function isOverdue(): bool
    {
        return $this->is_active && $this->dueDay() < today()->toDateString();
    }

    public function dueSoon(int $days = 7): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $today = today();
        $due = $this->dueDay();

        return $due >= $today->toDateString() && $due <= $today->addDays($days)->toDateString();
    }

    /** The due date as Y-m-d text: the date cast builds a new object on every read, too slow for a long list of plans. */
    private function dueDay(): string
    {
        return substr($this->attributes['next_due_date'], 0, 10);
    }
}
