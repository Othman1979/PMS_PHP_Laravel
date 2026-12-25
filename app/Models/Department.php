<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'name_en', 'name_ar', 'is_active'])]
class Department extends Model
{
    use HasLocalizedName;

    protected $with = ['branch'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('branch_id')->orderBy(static::nameColumn());
    }

    #[Scope]
    protected function inBranch(Builder $query, ?int $branchId): void
    {
        $query->when($branchId, fn (Builder $q) => $q->where('branch_id', $branchId));
    }

    public function getLocalizedNameAttribute(): string
    {
        $name = $this->{static::nameColumn()};

        return $this->branch !== null && Branch::isMulti() ? $name.' - '.$this->branch->localized_name : $name;
    }
}
