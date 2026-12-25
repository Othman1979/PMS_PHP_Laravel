<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedName;
use App\Models\Concerns\Remembered;
use App\Models\Concerns\RemembersRelated;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'name_en', 'name_ar', 'is_active'])]
class Department extends Model
{
    use HasLocalizedName, Remembered, RemembersRelated;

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

    public function getLocalizedNameAttribute(): string
    {
        $name = $this->{static::nameColumn()};

        return $this->branch !== null && Branch::isMulti() ? $name.' - '.$this->branch->localized_name : $name;
    }
}
