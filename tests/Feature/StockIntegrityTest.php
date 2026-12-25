<?php

namespace Tests\Feature;

use App\Enums\PurchaseRequestStatus;
use App\Models\GoodsReceipt;
use App\Models\PurchaseRequest;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private SparePart $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
        $this->part = SparePart::where('name', 'Door Gasket (Universal)')->firstOrFail();
    }

    private function purchase(PurchaseRequestStatus $status): PurchaseRequest
    {
        return PurchaseRequest::create(['number' => 'PR-T-1', 'created_by_id' => User::where('username', 'coord')->value('id'), 'status' => $status]);
    }

    /** Another user finishes the same purchase right after this request has read it. */
    private function changeMeanwhile(PurchaseRequestStatus $status): void
    {
        $changed = false;
        PurchaseRequest::retrieved(function (PurchaseRequest $purchase) use (&$changed, $status) {
            if (! $changed) {
                $changed = true;
                DB::table('purchase_requests')->where('id', $purchase->id)->update(['status' => $status->value]);
            }
        });
    }

    /** @return array<string, mixed> */
    private function delivery(int $quantity = 5): array
    {
        return ['items' => [['spare_part_id' => $this->part->id, 'quantity' => $quantity, 'unit_price' => 60]]];
    }

    /** @return array<string, mixed> */
    private function partForm(array $changes): array
    {
        return [...$this->part->only(['name', 'quantity', 'minimum_quantity', 'unit_cost']), ...$changes];
    }

    public function test_receiving_adds_stock_at_the_average_cost_and_records_the_movement(): void
    {
        $purchase = $this->purchase(PurchaseRequestStatus::Approved);

        $this->post(route('purchases.receive.store', $purchase), $this->delivery())->assertSessionHasNoErrors();

        $this->assertSame(15, $this->part->fresh()->quantity);
        $this->assertSame('50.00', $this->part->fresh()->unit_cost);
        $this->assertSame(PurchaseRequestStatus::Received, $purchase->fresh()->status);
        $this->assertDatabaseHas('stock_movements', [
            'spare_part_id' => $this->part->id, 'type' => 'Receipt', 'quantity' => 5, 'balance_after' => 15, 'unit_cost' => 60,
            'goods_receipt_id' => GoodsReceipt::query()->sole()->id,
        ]);
    }

    public function test_a_delivery_already_received_is_not_added_to_stock_again(): void
    {
        $purchase = $this->purchase(PurchaseRequestStatus::Approved);
        $this->changeMeanwhile(PurchaseRequestStatus::Received);

        $this->post(route('purchases.receive.store', $purchase), $this->delivery())->assertRedirect(route('purchases.show', $purchase));

        $this->assertSame(10, $this->part->fresh()->quantity);
        $this->assertSame(0, GoodsReceipt::count());
    }

    public static function decisions(): array
    {
        return [
            'approve after cancel' => ['approve', PurchaseRequestStatus::Cancelled],
            'reject after approve' => ['reject', PurchaseRequestStatus::Approved],
            'cancel after approve' => ['cancel', PurchaseRequestStatus::Approved],
        ];
    }

    #[DataProvider('decisions')]
    public function test_a_late_decision_does_not_replace_the_first_one(string $action, PurchaseRequestStatus $first): void
    {
        $purchase = $this->purchase(PurchaseRequestStatus::PendingApproval);
        $this->changeMeanwhile($first);

        $this->post(route("purchases.{$action}", $purchase))->assertRedirect(route('purchases.show', $purchase));

        $this->assertSame($first, $purchase->fresh()->status);
    }

    public function test_an_invoice_that_cannot_be_stored_is_refused(): void
    {
        $purchase = $this->purchase(PurchaseRequestStatus::Approved);

        $this->post(route('purchases.receive.store', $purchase), [
            ...$this->delivery(), 'attachment' => UploadedFile::fake()->create('invoice.zip', 10),
        ])->assertSessionHasErrors('attachment');

        $this->assertSame(PurchaseRequestStatus::Approved, $purchase->fresh()->status);
    }

    public static function partEdits(): array
    {
        return [
            'only renamed' => [['name' => 'Gasket', 'quantity' => 10], 7, []],
            'raised by two' => [['quantity' => 12], 9, [2]],
            'lowered below what is left' => [['quantity' => 0], 0, [-7]],
        ];
    }

    #[DataProvider('partEdits')]
    public function test_editing_a_part_applies_only_the_typed_difference(array $typed, int $expected, array $movements): void
    {
        $form = $this->partForm(['quantity_shown' => $this->part->quantity, ...$typed]);
        DB::table('spare_parts')->where('id', $this->part->id)->update(['quantity' => 7]);

        $this->put(route('parts.update', $this->part), $form)->assertSessionHasNoErrors();

        $this->assertSame($expected, $this->part->fresh()->quantity);
        $this->assertSame($movements, StockMovement::where('spare_part_id', $this->part->id)->pluck('quantity')->all());
    }

    public function test_a_form_without_the_shown_quantity_still_sets_the_typed_one(): void
    {
        $this->put(route('parts.update', $this->part), $this->partForm(['quantity' => 4]))->assertSessionHasNoErrors();

        $this->assertSame(4, $this->part->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', ['spare_part_id' => $this->part->id, 'quantity' => -6, 'balance_after' => 4]);
    }

    public function test_a_quantity_the_column_cannot_hold_is_refused(): void
    {
        $this->put(route('parts.update', $this->part), $this->partForm(['quantity' => 3000000000, 'minimum_quantity' => 3000000000]))
            ->assertSessionHasErrors(['quantity', 'minimum_quantity']);

        $this->assertSame(10, $this->part->fresh()->quantity);
    }

    public static function partWrites(): array
    {
        return [
            'adjust' => ['post', 'parts.adjust'],
            'edit' => ['put', 'parts.update'],
        ];
    }

    #[DataProvider('partWrites')]
    public function test_a_part_deleted_meanwhile_is_reported_as_missing(string $method, string $route): void
    {
        SparePart::retrieved(fn (SparePart $part) => DB::table('spare_parts')->where('id', $part->id)->delete());

        $this->{$method}(route($route, $this->part), $this->partForm(['delta' => 1]))->assertNotFound();
    }

    public function test_edit_form_sends_the_quantity_it_showed(): void
    {
        $part = SparePart::create(['name' => 'Filter', 'unit' => 'pc', 'quantity' => 7, 'unit_cost' => 1, 'minimum_quantity' => 0]);

        $this->actingAs(User::where('username', 'admin')->firstOrFail())->get(route('parts.edit', $part))
            ->assertOk()->assertSee('name="quantity_shown" value="7"', false);
    }
}
