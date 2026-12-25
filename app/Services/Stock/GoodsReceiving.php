<?php

namespace App\Services\Stock;

use App\Enums\PurchaseRequestStatus;
use App\Enums\StockMovementType;
use App\Models\GoodsReceipt;
use App\Models\PurchaseRequest;
use App\Models\SparePart;
use App\Services\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

class GoodsReceiving
{
    public function __construct(private FileUploadService $files) {}

    /**
     * Records the delivery and adds it to stock; null when the purchase is no longer waiting for one.
     *
     * @param  array<string, mixed>  $receipt
     * @param  iterable<array<string, mixed>>  $lines
     */
    public function receive(PurchaseRequest $purchase, array $receipt, iterable $lines, ?UploadedFile $invoice, int $userId): ?GoodsReceipt
    {
        return $purchase->whileStill(PurchaseRequestStatus::Approved, function (PurchaseRequest $purchase) use ($receipt, $lines, $invoice, $userId) {
            $receipt = $purchase->receipts()->create([
                ...$receipt,
                'received_at' => now(),
                'received_by_id' => $userId,
                'attachment_url' => $this->files->url($invoice, 'receipts'),
            ]);
            foreach ($lines as $line) {
                $this->add($receipt, $line);
            }
            $purchase->update(['status' => PurchaseRequestStatus::Received]);

            return $receipt;
        });
    }

    /** @param  array<string, mixed>  $line */
    private function add(GoodsReceipt $receipt, array $line): void
    {
        $quantity = (int) $line['quantity'];
        $price = (float) ($line['unit_price'] ?? 0);
        $part = $this->part($line, $price);
        /* A delivery without a price says nothing about the cost, so the stock keeps the one it has. */
        $cost = $price > 0 ? $price : (float) $part->unit_cost;
        $total = $part->quantity + $quantity;
        $part->unit_cost = round($total > 0 ? ($part->quantity * (float) $part->unit_cost + $quantity * $cost) / $total : $cost, 2);

        StockLedger::move($part, $quantity, StockMovementType::Receipt, $receipt->received_by_id, [
            'unit_cost' => $cost,
            'goods_receipt_id' => $receipt->id,
            'note' => $receipt->supplier,
        ]);
        $receipt->items()->create([
            'spare_part_id' => $part->id,
            'part_name' => $part->name,
            ...$part->only(['part_number', 'manufacturer', 'unit']),
            'quantity' => $quantity,
            'unit_price' => $price,
            'notes' => $line['notes'] ?? null,
        ]);
    }

    /**
     * The chosen part, one with the same name, or a new one, updated with the details written on the delivery. A part keeps the number it has.
     *
     * @param  array<string, mixed>  $line
     */
    private function part(array $line, float $price): SparePart
    {
        $name = (string) ($line['part_name'] ?? '');
        $part = filled($line['spare_part_id'] ?? null) ? StockLedger::lock((int) $line['spare_part_id']) : null;
        if ($name !== '') {
            $part ??= SparePart::query()->lockForUpdate()->firstWhere('name', $name);
        }
        $part ??= new SparePart(['name' => $name, 'quantity' => 0, 'unit_cost' => $price, 'minimum_quantity' => 0]);

        return $part->fill(Arr::whereNotNull(Arr::only($line, [...($part->exists ? [] : ['part_number']), 'manufacturer', 'unit'])));
    }
}
