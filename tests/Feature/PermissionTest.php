<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Every write action needs its own permission, not only the view permission of its screen (Section 3.1),
 * cost stays hidden without products.update_cost (FR-SEC-02) and search respects stores (FR-SEC-01).
 * Uses the demo data: one user per built-in role.
 */
class PermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function as(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    /** [method, url, permission it needs] for every protected write action. */
    private function actions(): array
    {
        $product = Product::where('sku', 'BEV-0001')->firstOrFail()->id;
        $supplier = Supplier::firstOrFail()->id;
        $draft = Purchase::where('status', 'draft')->firstOrFail()->id;

        return [
            ['GET', '/products/create', 'products.create'], ['POST', '/products', 'products.create'],
            ['GET', "/products/$product/edit", 'products.update'], ['PUT', "/products/$product", 'products.update'],
            ['DELETE', "/products/$product", 'products.delete'],
            ['GET', '/suppliers/create', 'suppliers.create'], ['POST', '/suppliers', 'suppliers.create'],
            ['GET', "/suppliers/$supplier/edit", 'suppliers.update'], ['PUT', "/suppliers/$supplier", 'suppliers.update'],
            ['DELETE', "/suppliers/$supplier", 'suppliers.delete'],
            ['GET', '/purchases/create', 'purchases.create'], ['POST', '/purchases', 'purchases.create'],
            ['GET', "/purchases/$draft/edit", 'purchases.update'], ['PUT', "/purchases/$draft", 'purchases.update'],
            ['DELETE', "/purchases/$draft", 'purchases.delete'],
            ['GET', '/supplier-payments/create', 'supplier_payments.create'], ['POST', '/supplier-payments', 'supplier_payments.create'],
        ];
    }

    public function test_every_role_is_refused_the_write_actions_it_lacks_and_allowed_the_ones_it_has(): void
    {
        $users = User::where('email', 'like', '%@corestock24.test')->get();
        $this->assertCount(6, $users);
        $actions = $this->actions();

        foreach ($users as $user) {
            foreach ($actions as [$method, $url, $permission]) {
                $this->actingAs($user);
                DB::beginTransaction();                 // an allowed delete must not remove the record for the next role
                $status = $this->call($method, $url)->getStatusCode();
                DB::rollBack();
                $label = "{$user->email} $method $url";
                if ($user->can($permission)) {
                    $this->assertNotSame(403, $status, "$label should be allowed ($permission)");
                } else {
                    $this->assertSame(403, $status, "$label should be refused without $permission");
                }
            }
        }
    }

    public function test_bulk_delete_needs_the_delete_permission(): void
    {
        $product = Product::where('sku', 'BEV-0001')->firstOrFail();
        $user = $this->as('manager@corestock24.test');
        $role = $user->role;
        $role->update(['permissions' => array_values(array_diff($role->permissions, ['products.delete']))]);

        $this->post(route('products.bulk'), ['action' => 'delete', 'ids' => [$product->id]])->assertForbidden();
        $this->post(route('products.bulk'), ['action' => 'deactivate', 'ids' => [$product->id]])->assertRedirect();
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_product_search_hides_cost_and_other_stores_stock(): void
    {
        $this->as('keeper@corestock24.test');          // no products.update_cost; works only in the warehouse
        $row = $this->getJson(route('lookup.products', ['q' => 'BEV-0001']))->assertOk()->json(0);
        $this->assertNull($row['cost_price']);
        $this->assertNotNull($row['selling_price']);

        $main = \App\Models\Store::where('code', 'MAIN')->value('id');
        $row = $this->getJson(route('lookup.products', ['q' => 'BEV-0001', 'store_id' => $main]))->json(0);
        $this->assertNull($row['on_hand'], 'stock of a store the keeper cannot access');

        $this->as('cashier@corestock24.test');
        $this->assertNull($this->getJson(route('lookup.products', ['q' => 'BEV-0001']))->json('0.cost_price'));

        $this->as('purchaser@corestock24.test');       // fills purchase lines from it
        $this->assertGreaterThan(0, $this->getJson(route('lookup.products', ['q' => 'BEV-0001']))->json('0.cost_price'));
    }

    public function test_global_search_shows_only_what_the_user_may_see(): void
    {
        $purchase = Purchase::firstOrFail();

        $this->as('cashier@corestock24.test');         // no purchases.view, no suppliers.view
        $this->get(route('search', ['q' => $purchase->number]))->assertOk()->assertDontSee(route('purchases.show', $purchase));
        $this->get(route('search', ['q' => Supplier::firstOrFail()->name]))->assertOk()->assertDontSee(route('suppliers.show', Supplier::firstOrFail()));

        $this->as('admin@corestock24.test');
        $this->get(route('search', ['q' => $purchase->number]))->assertOk()->assertSee(route('purchases.show', $purchase));
    }

    public function test_a_transfer_request_can_be_changed_by_its_requester_but_an_approved_draft_cannot(): void
    {
        $transfer = StockTransfer::where('status', 'requested')->firstOrFail();
        $this->as('purchaser@corestock24.test');       // can raise requests, lacks products.transfer_stock

        $this->get(route('transfers.edit', $transfer))->assertOk();

        $transfer->update(['status' => 'draft']);      // approved by the source store
        $this->get(route('transfers.edit', $transfer))->assertForbidden();
        $this->put(route('transfers.update', $transfer), [])->assertForbidden();
        $this->delete(route('transfers.destroy', $transfer))->assertForbidden();
        $this->assertModelExists($transfer);

        $this->as('manager@corestock24.test');         // has products.transfer_stock
        $this->get(route('transfers.edit', $transfer))->assertOk();
    }
}
