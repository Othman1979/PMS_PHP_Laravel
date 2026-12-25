<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['spare_part_id', 'date', 'type', 'quantity', 'balance_after', 'unit_cost', 'goods_receipt_id', 'maintenance_request_id', 'user_id', 'note'])]
class StockMovement extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['type' => StockMovementType::class, 'date' => 'datetime', 'unit_cost' => 'decimal:2'];
    }

    /** Newest first, with the names each movement refers to; read it with toBase(), models are too slow for long lists. */
    #[Scope]
    protected function detailed(Builder $query): void
    {
        $query->leftJoin('spare_parts', 'spare_parts.id', '=', 'stock_movements.spare_part_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
            ->leftJoin('goods_receipts', 'goods_receipts.id', '=', 'stock_movements.goods_receipt_id')
            ->leftJoin('purchase_requests', 'purchase_requests.id', '=', 'goods_receipts.purchase_request_id')
            ->leftJoin('maintenance_requests', 'maintenance_requests.id', '=', 'stock_movements.maintenance_request_id')
            ->leftJoin('equipment', 'equipment.id', '=', 'maintenance_requests.equipment_id')
            ->select(['stock_movements.*', 'spare_parts.name as part', 'spare_parts.part_number', 'users.full_name as user',
                'goods_receipts.number as receipt', 'goods_receipts.supplier', 'purchase_requests.number as purchase',
                'maintenance_requests.request_number', 'maintenance_requests.department_id', 'equipment.name as equipment', 'equipment.department_id as equipment_department_id'])
            ->orderByDesc('stock_movements.date')->orderByDesc('stock_movements.id');
    }

    public function sparePart(): BelongsTo
    {
        return $this->belongsTo(SparePart::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
