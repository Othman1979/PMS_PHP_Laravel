<?php

namespace App\Models;

use App\Enums\PurchaseRequestStatus;
use App\Models\Concerns\AnnouncesChanges;
use App\Models\Concerns\Numbered;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['number', 'created_by_id', 'reason', 'status', 'decision_by_id', 'decision_at', 'decision_note'])]
class PurchaseRequest extends Model
{
    use AnnouncesChanges, Numbered;

    protected static function numbering(): array
    {
        return ['column' => 'number', 'series' => 'PR-'.now()->year.'-', 'digits' => 5];
    }

    protected function casts(): array
    {
        return ['status' => PurchaseRequestStatus::class, 'decision_at' => 'datetime'];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function decisionBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_by_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    /**
     * Applies the change to the locked, current record; null when someone has moved it on from this status meanwhile.
     *
     * @template T
     *
     * @param  Closure(self): T  $change
     * @return T|null
     */
    public function whileStill(PurchaseRequestStatus $status, Closure $change): mixed
    {
        return DB::transaction(function () use ($status, $change) {
            $current = self::query()->lockForUpdate()->findOrFail($this->id);

            return $current->status === $status ? $change($current) : null;
        });
    }

    public function estimatedTotal(): float
    {
        return (float) $this->items->sum(fn (PurchaseRequestItem $i) => $i->quantity * (float) $i->estimated_unit_price);
    }
}
