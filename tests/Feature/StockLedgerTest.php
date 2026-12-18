<?php

namespace Tests\Feature;

use App\Exceptions\StockException;
use App\Models\AdjustmentReason;
use App\Models\Batch;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockAdjustment;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Services\DocumentNumber;
use App\Services\Documents\CompleteRefund;
use App\Services\Documents\CompleteSale;
use App\Services\Documents\DispatchTransfer;
use App\Services\Documents\PostAdjustment;
use App\Services\Documents\ReceiveTransfer;
use App\Services\Stock\StockLedger;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ledger business rules from SRS Section 6, exercised against a real database.
 */
class StockLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Store $main;

    private Store $wh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
        $this->admin = User::first();
        $this->main = Store::where('code', 'MAIN')->first();
        $this->wh = Store::create(['code' => 'WH', 'name' => 'Warehouse', 'store_type' => 'warehouse']);
        $this->admin->stores()->sync([$this->main->id, $this->wh->id]);
        $this->actingAs($this->admin);
    }

    private function product(array $attrs = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Test item', 'sku' => 'T-'.uniqid(), 'unit_id' => Unit::where('code', 'pc')->value('id'),
            'selling_price' => 100, 'cost_price' => 60, 'reorder_level' => 5,
        ], $attrs));
    }

    private function openingStock(Product $product, float $qty, float $cost, ?string $batch = null, ?string $expires = null): void
    {
        $adj = StockAdjustment::create([
            'number' => DocumentNumber::next('adjustment', $this->main),
            'store_id' => $this->main->id, 'adjustment_date' => today(),
            'reason_id' => AdjustmentReason::where('code', 'opening_stock')->value('id'),
        ]);
        $adj->lines()->create(['product_id' => $product->id, 'direction' => 'in', 'qty' => $qty, 'unit_cost' => $cost, 'batch_number' => $batch, 'expires_at' => $expires]);
        app(PostAdjustment::class)->handle($adj, $this->admin);
    }

    public function test_posting_an_opening_adjustment_creates_a_level_and_an_opening_movement(): void
    {
        $p = $this->product();
        $this->openingStock($p, 10, 50);

        $level = StockLevel::where('product_id', $p->id)->where('store_id', $this->main->id)->first();
        $this->assertEquals(10, $level->on_hand);
        $this->assertEquals(50, $level->avg_cost);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $p->id, 'type' => 'opening', 'qty' => 10, 'balance_after' => 10]);
    }

    public function test_moving_average_cost_is_recalculated_on_incoming_stock(): void
    {
        $p = $this->product();
        $this->openingStock($p, 10, 50);
        app(StockLedger::class)->post(['product' => $p, 'store_id' => $this->main->id, 'type' => 'purchase', 'qty' => 10, 'unit_cost' => 70]);

        $this->assertEquals(60, StockLevel::where('product_id', $p->id)->first()->avg_cost);   // (10*50 + 10*70) / 20
    }

    public function test_outgoing_stock_is_blocked_below_zero_when_overselling_is_off(): void
    {
        $p = $this->product();
        $this->openingStock($p, 3, 50);

        $this->expectException(StockException::class);
        app(StockLedger::class)->post(['product' => $p, 'store_id' => $this->main->id, 'type' => 'sale', 'qty' => -5]);
    }

    public function test_drafts_never_touch_stock_and_posted_documents_are_locked(): void
    {
        $p = $this->product();
        $adj = StockAdjustment::create(['number' => DocumentNumber::next('adjustment', $this->main), 'store_id' => $this->main->id, 'adjustment_date' => today()]);
        $adj->lines()->create(['product_id' => $p->id, 'direction' => 'in', 'qty' => 5, 'unit_cost' => 10]);
        $this->assertEquals(0, StockMovement::count());

        app(PostAdjustment::class)->handle($adj, $this->admin);
        $this->assertEquals(1, StockMovement::count());

        $this->expectException(StockException::class);
        app(PostAdjustment::class)->handle($adj->fresh(), $this->admin);   // cannot post twice
    }

    public function test_movements_are_immutable(): void
    {
        $p = $this->product();
        $this->openingStock($p, 5, 10);
        $movement = StockMovement::first();
        $this->assertFalse($movement->delete());
        $movement->qty = 99;
        $this->assertFalse($movement->save());
        $this->assertEquals(5, $movement->fresh()->qty);
    }

    public function test_transfer_moves_stock_between_stores_in_two_steps(): void
    {
        $p = $this->product();
        $this->openingStock($p, 20, 40);

        $trf = StockTransfer::create(['number' => DocumentNumber::next('transfer', $this->main), 'from_store_id' => $this->main->id, 'to_store_id' => $this->wh->id, 'transfer_date' => today()]);
        $line = $trf->lines()->create(['product_id' => $p->id, 'qty' => 8]);

        app(DispatchTransfer::class)->handle($trf, $this->admin);
        $this->assertEquals(12, app(StockLedger::class)->onHand($p->id, null, $this->main->id));
        $this->assertEquals(0, app(StockLedger::class)->onHand($p->id, null, $this->wh->id));
        $this->assertEquals('in_transit', $trf->fresh()->status);

        app(ReceiveTransfer::class)->handle($trf->fresh(), $this->admin, [$line->id => ['received_qty' => 6, 'returned_qty' => 2, 'written_off_qty' => 0]]);
        $this->assertEquals(6, app(StockLedger::class)->onHand($p->id, null, $this->wh->id));
        $this->assertEquals(14, app(StockLedger::class)->onHand($p->id, null, $this->main->id));   // 2 returned to source
        $this->assertEquals(40, app(StockLedger::class)->averageCost($p->id, null, $this->wh->id));
    }

    public function test_transfer_cannot_dispatch_more_than_available(): void
    {
        $p = $this->product();
        $this->openingStock($p, 2, 40);
        $trf = StockTransfer::create(['number' => DocumentNumber::next('transfer', $this->main), 'from_store_id' => $this->main->id, 'to_store_id' => $this->wh->id, 'transfer_date' => today()]);
        $trf->lines()->create(['product_id' => $p->id, 'qty' => 3]);

        $this->expectException(StockException::class);
        app(DispatchTransfer::class)->handle($trf, $this->admin);
    }

    public function test_batch_tracked_products_require_a_batch_and_sell_fefo(): void
    {
        $p = $this->product(['track_batches' => true, 'track_expiry' => true]);
        $this->openingStock($p, 5, 10, 'LATE', today()->addDays(60)->toDateString());
        $this->openingStock($p, 5, 10, 'EARLY', today()->addDays(10)->toDateString());

        $sale = app(CompleteSale::class)->handle($this->main, $this->admin, [['product_id' => $p->id, 'qty' => 7]]);

        $early = Batch::where('batch_number', 'EARLY')->first();
        $late = Batch::where('batch_number', 'LATE')->first();
        $this->assertEquals(0, $early->on_hand);     // consumed first
        $this->assertEquals(3, $late->on_hand);
        $this->assertEquals(2, StockMovement::where('reference_type', 'sale')->where('reference_id', $sale->id)->count());
    }

    public function test_expired_batches_are_skipped_without_the_override_permission(): void
    {
        $p = $this->product(['track_batches' => true]);
        $this->openingStock($p, 5, 10, 'OLD', today()->subDay()->toDateString());

        $this->expectException(StockException::class);
        $cashier = User::create(['name' => 'Cashier', 'email' => 'c@x.test', 'password' => 'password', 'role_id' => Role::where('slug', 'cashier')->value('id')]);
        $cashier->stores()->sync([$this->main->id]);
        app(CompleteSale::class)->handle($this->main, $cashier, [['product_id' => $p->id, 'qty' => 1]]);
    }

    public function test_kit_sales_draw_stock_from_components(): void
    {
        $a = $this->product(['name' => 'A']);
        $b = $this->product(['name' => 'B']);
        $this->openingStock($a, 10, 5);
        $this->openingStock($b, 10, 8);
        $kit = $this->product(['name' => 'Kit', 'type' => 'kit', 'selling_price' => 50]);
        $kit->kitComponents()->createMany([
            ['component_product_id' => $a->id, 'qty' => 1],
            ['component_product_id' => $b->id, 'qty' => 2],
        ]);

        $sale = app(CompleteSale::class)->handle($this->main, $this->admin, [['product_id' => $kit->id, 'qty' => 3]]);

        $this->assertEquals(7, app(StockLedger::class)->onHand($a->id, null, $this->main->id));
        $this->assertEquals(4, app(StockLedger::class)->onHand($b->id, null, $this->main->id));
        $this->assertNull(StockLevel::where('product_id', $kit->id)->first());          // kits hold no stock
        $this->assertEquals(3 * (5 + 16), $sale->cost_total);                               // COGS from components
    }

    public function test_refund_restocks_at_the_original_sale_cost_and_can_be_voided(): void
    {
        $p = $this->product();
        $this->openingStock($p, 10, 30);
        $sale = app(CompleteSale::class)->handle($this->main, $this->admin, [['product_id' => $p->id, 'qty' => 4]]);
        $line = $sale->lines()->first();

        $refund = app(CompleteRefund::class)->handle($sale, $this->admin, [$line->id => ['qty' => 1, 'restock' => true]]);
        $this->assertEquals(7, app(StockLedger::class)->onHand($p->id, null, $this->main->id));
        $this->assertDatabaseHas('stock_movements', ['type' => 'return', 'qty' => 1, 'unit_cost' => 30]);

        app(CompleteRefund::class)->void($refund, $this->admin);
        $this->assertEquals(6, app(StockLedger::class)->onHand($p->id, null, $this->main->id));
        $this->assertEquals(0, $line->fresh()->refunded_qty);
    }

    public function test_document_numbers_follow_the_format_and_reset_per_period(): void
    {
        $n1 = DocumentNumber::next('purchase', $this->main, now()->setDate(2026, 1, 15));
        $n2 = DocumentNumber::next('purchase', $this->main, now()->setDate(2026, 1, 20));
        $n3 = DocumentNumber::next('purchase', $this->main, now()->setDate(2026, 2, 1));

        $this->assertEquals('PUR-MAIN-202601-0001', $n1);
        $this->assertEquals('PUR-MAIN-202601-0002', $n2);
        $this->assertEquals('PUR-MAIN-202602-0001', $n3);
    }
}
