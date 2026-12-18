# Testing

`php artisan test` uses an in-memory SQLite database, so it does not touch real data, **provided that
`bootstrap/cache/config.php` does not exist** (see `SKILL.md`). SQLite ignores `lockForUpdate()` and allows some SQL that
MySQL refuses, so also open new pages and reports against MySQL with `check-pages.php`.

`tests/Feature/StockLedgerTest.php` shows how to test services directly, and `tests/Feature/PermissionTest.php` how to test
every role against the demo data (`DatabaseSeeder`). For a screen, test through HTTP as the role that
will use it:

```php
class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    private Store $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);                        // roles, units, reasons, currencies, MAIN store
        $this->main = Store::where('code', 'MAIN')->first();
        $this->actingAs($this->user('store_keeper'));          // a slug from Permissions::roleTemplates()
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => $role, 'email' => "$role@example.test", 'password' => 'secret-123', 'is_active' => true,
            'role_id' => Role::where('slug', $role)->value('id'),
        ]);
        $user->stores()->sync([$this->main->id]);              // staff see only their stores

        return $user;
    }

    private function product(float $stock): Product
    {
        $product = Product::create(['name' => 'Soap', 'sku' => 'T-'.uniqid(), 'unit_id' => Unit::where('code', 'pc')->value('id')]);
        app(StockLedger::class)->post(['product' => $product, 'store_id' => $this->main->id, 'type' => 'opening', 'qty' => $stock, 'unit_cost' => 60]);

        return $product;
    }
}
```

Useful assertions:

- Saved: `$this->post(route('deliveries.store'), $data)->assertSessionHasNoErrors()`
- Invalid input: `->assertSessionHasErrors('lines.0.qty')`
- Business rule (`StockException`): `->assertSessionHas('error')`, then check that stock and status did not change
- Wrong role or wrong store: `->assertForbidden()`
- Stock: `app(StockLedger::class)->onHand($product->id, null, $this->main->id)`
- History agrees: `$this->artisan('corestock:check-ledger')->assertSuccessful()`
- CSV: `$this->get(route('deliveries.export'))->streamedContent()`
- Posting twice: load the model, post it, then call the action class again with the old copy and expect `StockException`
