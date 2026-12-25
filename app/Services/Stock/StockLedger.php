<?php

namespace App\Services\Stock;

use App\Enums\StockMovementType;
use App\Models\SparePart;
use App\Models\StockMovement;

class StockLedger
{
    public static function lock(int $partId): ?SparePart
    {
        return SparePart::query()->lockForUpdate()->find($partId);
    }

    /** The part must come from lock() inside the caller's transaction. */
    public static function move(SparePart $part, int $change, StockMovementType $type, int $userId, array $movement = []): StockMovement
    {
        $part->quantity += $change;
        $part->save();

        return StockMovement::create([
            'spare_part_id' => $part->id,
            'date' => now(),
            'type' => $type,
            'quantity' => $change,
            'balance_after' => $part->quantity,
            'unit_cost' => $part->unit_cost,
            'user_id' => $userId,
            ...$movement,
        ]);
    }
}
