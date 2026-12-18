<?php

namespace Database\Seeders;

use App\Models\AdjustmentReason;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductLocation;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\TaxRule;
use App\Models\Unit;
use App\Models\User;
use App\Services\DocumentNumber;
use App\Services\Documents\CompleteRefund;
use App\Services\Documents\CompleteSale;
use App\Services\Documents\DispatchTransfer;
use App\Services\Documents\PostAdjustment;
use App\Services\Documents\ReceivePurchase;
use App\Services\Documents\RecordSupplierPayment;
use Illuminate\Database\Seeder;
use App\Exceptions\StockException;
use Illuminate\Support\Str;

/**
 * A sample grocery chain ("Sunrise Grocers") for demos. Every stock figure is created by posting
 * real documents through the services, so the ledger, levels, batches and costs are consistent.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Product::count() > 0) {
            $this->command?->warn('Demo data skipped: products already exist.');

            return;
        }

        $admin = User::where('email', 'admin@corestock24.test')->first();
        auth()->login($admin);

        // ---- Stores ---------------------------------------------------------------
        $main = Store::where('code', 'MAIN')->first();
        $main->update(['name' => 'Sunrise Grocers - Dhanmondi', 'address' => 'House 12, Road 7, Dhanmondi', 'city' => 'Dhaka', 'phone' => '01700-000001']);
        $wh = Store::firstOrCreate(['code' => 'WH'], ['name' => 'Central Warehouse', 'store_type' => 'warehouse', 'address' => 'Plot 4, Tejgaon I/A', 'city' => 'Dhaka', 'phone' => '01700-000002']);
        $uttara = Store::firstOrCreate(['code' => 'UTR'], ['name' => 'Sunrise Grocers - Uttara', 'store_type' => 'retail', 'address' => 'Sector 7, Uttara', 'city' => 'Dhaka', 'phone' => '01700-000003']);
        $admin->stores()->syncWithoutDetaching([$main->id, $wh->id, $uttara->id]);

        // ---- Users ----------------------------------------------------------------
        $users = [
            ['Nasrin Akter', 'manager@corestock24.test', 'inventory_manager', [$main->id, $wh->id, $uttara->id]],
            ['Rafiq Islam', 'keeper@corestock24.test', 'store_keeper', [$wh->id]],
            ['Tanvir Hasan', 'purchaser@corestock24.test', 'purchaser', [$main->id, $wh->id]],
            ['Farhana Yasmin', 'accounts@corestock24.test', 'accounts', []],
            ['Sumon Mia', 'cashier@corestock24.test', 'cashier', [$main->id]],
        ];
        foreach ($users as [$name, $email, $role, $storeIds]) {
            $u = User::firstOrCreate(['email' => $email], [
                'name' => $name, 'password' => 'password',
                'role_id' => Role::where('slug', $role)->value('id'),
                'current_store_id' => $storeIds[0] ?? $main->id,
            ]);
            $u->stores()->sync($storeIds);
        }

        // ---- Catalog masters --------------------------------------------------------
        $vat15 = TaxRule::where('rate_percent', 15)->first();
        $vat5 = TaxRule::where('rate_percent', 5)->first();
        $zero = TaxRule::where('rate_percent', 0)->first();

        $cats = [];
        foreach (['Beverages' => $vat15, 'Snacks' => $vat15, 'Dairy & Chilled' => $vat5, 'Grocery Staples' => $zero, 'Household' => $vat15, 'Personal Care' => $vat15, 'Services' => $vat15] as $name => $tax) {
            $cats[$name] = Category::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'tax_rule_id' => $tax?->id, 'sort_order' => count($cats) + 1]);
        }
        $cats['Soft Drinks'] = Category::firstOrCreate(['slug' => 'soft-drinks'], ['name' => 'Soft Drinks', 'parent_id' => $cats['Beverages']->id, 'sort_order' => 1]);
        $cats['Juices'] = Category::firstOrCreate(['slug' => 'juices'], ['name' => 'Juices', 'parent_id' => $cats['Beverages']->id, 'sort_order' => 2]);

        $brands = [];
        foreach (['Pran', 'Coca-Cola', 'Aarong Dairy', 'Nestlé', 'Unilever', 'Fresh', 'ACI', 'Radhuni', 'Milk Vita', 'Sunrise'] as $b) {
            $brands[$b] = Brand::firstOrCreate(['name' => $b]);
        }

        $pc = Unit::where('code', 'pc')->first();
        $kg = Unit::where('code', 'kg')->first();
        $g = Unit::where('code', 'g')->first();
        $case = Unit::where('code', 'case')->first();
        $dz = Unit::where('code', 'dz')->first();
        $l = Unit::where('code', 'l')->first();

        // ---- Suppliers ---------------------------------------------------------------
        $suppliers = [];
        foreach ([
            ['Pran-RFL Distribution', 'Mr. Kabir', '01811-100100', 'orders@pran-dist.example', 'Narayanganj', 30, 'Pran'],
            ['Transcom Beverages', 'Ms. Sultana', '01811-200200', 'sales@transcom-bev.example', 'Dhaka', 15, 'Coca-Cola'],
            ['Aarong Dairy Wholesale', 'Mr. Rahman', '01811-300300', 'wholesale@aarongdairy.example', 'Gazipur', 7, 'Aarong Dairy'],
            ['Metro Cash & Carry', 'Mr. Chowdhury', '01811-400400', 'b2b@metro.example', 'Dhaka', 0, null],
            ['ACI Consumer Brands', 'Ms. Nahar', '01811-500500', 'orders@aci.example', 'Dhaka', 45, 'ACI'],
        ] as [$name, $contact, $phone, $email, $city, $terms]) {
            $suppliers[$name] = Supplier::create([
                'code' => DocumentNumber::next('supplier'),
                'name' => $name, 'business_name' => $name.' Ltd.', 'contact_person' => $contact,
                'phone' => $phone, 'email' => $email, 'address_line1' => 'Head office', 'city' => $city,
                'payment_terms_days' => $terms, 'default_currency_code' => 'USD',
            ]);
        }

        // ---- Products ----------------------------------------------------------------
        // [name, sku, barcode, category, brand, unit, selling, cost, reorder, reorderQty, extra]
        $products = [
            ['Coca-Cola 500ml', 'BEV-0001', '5449000000996', 'Soft Drinks', 'Coca-Cola', $pc, 0.35, 0.26, 48, 96, ['purchase_unit_id' => $case->id, 'purchase_unit_factor' => 24, 'preferred_supplier_id' => $suppliers['Transcom Beverages']->id, 'markup_percent' => 35]],
            ['Sprite 500ml', 'BEV-0002', '5449000014535', 'Soft Drinks', 'Coca-Cola', $pc, 0.35, 0.26, 48, 96, ['purchase_unit_id' => $case->id, 'purchase_unit_factor' => 24, 'preferred_supplier_id' => $suppliers['Transcom Beverages']->id]],
            ['Pran Mango Juice 250ml', 'BEV-0003', '8941100100103', 'Juices', 'Pran', $pc, 0.25, 0.18, 36, 72, ['purchase_unit_id' => $case->id, 'purchase_unit_factor' => 24, 'preferred_supplier_id' => $suppliers['Pran-RFL Distribution']->id, 'track_expiry' => true, 'track_batches' => true]],
            ['Mum Mineral Water 1L', 'BEV-0004', '8941100100110', 'Beverages', 'Pran', $pc, 0.2, 0.14, 60, 120, ['purchase_unit_id' => $case->id, 'purchase_unit_factor' => 12]],
            ['Pran Potato Crackers 25g', 'SNK-0001', '8941100200201', 'Snacks', 'Pran', $pc, 0.1, 0.07, 100, 200, ['preferred_supplier_id' => $suppliers['Pran-RFL Distribution']->id]],
            ['Lays Classic 52g', 'SNK-0002', '028400064057', 'Snacks', 'Fresh', $pc, 0.6, 0.45, 24, 48, []],
            ['Nestlé KitKat 4 Finger', 'SNK-0003', '7613034626844', 'Snacks', 'Nestlé', $pc, 0.85, 0.66, 24, 48, ['preferred_supplier_id' => $suppliers['Metro Cash & Carry']->id]],
            ['Aarong Full Cream Milk 1L', 'DRY-0001', '8941200300301', 'Dairy & Chilled', 'Aarong Dairy', $pc, 0.95, 0.8, 30, 60, ['track_batches' => true, 'track_expiry' => true, 'preferred_supplier_id' => $suppliers['Aarong Dairy Wholesale']->id]],
            ['Aarong Sweet Yogurt 500g', 'DRY-0002', '8941200300318', 'Dairy & Chilled', 'Aarong Dairy', $pc, 1.4, 1.1, 12, 24, ['track_batches' => true, 'track_expiry' => true, 'preferred_supplier_id' => $suppliers['Aarong Dairy Wholesale']->id]],
            ['Milk Vita Butter 200g', 'DRY-0003', '8941200300325', 'Dairy & Chilled', 'Milk Vita', $pc, 2.1, 1.75, 10, 20, ['track_expiry' => true, 'track_batches' => true]],
            ['Miniket Rice (loose)', 'GRO-0001', null, 'Grocery Staples', 'Sunrise', $kg, 0.78, 0.68, 50, 200, ['sold_by_weight' => true, 'scale_plu' => '10001', 'purchase_unit_id' => $kg->id]],
            ['Red Lentil (Masoor Dal) 1kg', 'GRO-0002', '8941300400401', 'Grocery Staples', 'Radhuni', $pc, 1.35, 1.18, 20, 50, []],
            ['Radhuni Turmeric Powder 200g', 'GRO-0003', '8941300400418', 'Grocery Staples', 'Radhuni', $pc, 0.65, 0.52, 15, 30, []],
            ['Sugar 1kg', 'GRO-0004', '8941300400425', 'Grocery Staples', 'Sunrise', $pc, 1.25, 1.12, 30, 60, []],
            ['Rupchanda Soybean Oil', 'GRO-0005', null, 'Grocery Staples', 'ACI', $pc, 0, 0, 10, 24, ['type' => 'variant', 'preferred_supplier_id' => $suppliers['ACI Consumer Brands']->id]],
            ['Surf Excel 1kg', 'HOU-0001', '8901030620010', 'Household', 'Unilever', $pc, 2.3, 1.98, 12, 24, []],
            ['Vim Dishwash Bar 300g', 'HOU-0002', '8901030620027', 'Household', 'Unilever', $pc, 0.4, 0.32, 24, 48, []],
            ['Lifebuoy Soap 100g', 'PER-0001', '8901030620034', 'Personal Care', 'Unilever', $pc, 0.45, 0.36, 36, 72, ['purchase_unit_id' => $dz->id]],
            ['Pepsodent Toothpaste 150g', 'PER-0002', '8901030620041', 'Personal Care', 'Unilever', $pc, 1.1, 0.9, 12, 24, []],
            ['ACI Aerosol 475ml', 'HOU-0003', '8941400500501', 'Household', 'ACI', $pc, 3.2, 2.7, 6, 12, ['preferred_supplier_id' => $suppliers['ACI Consumer Brands']->id]],
            ['Breakfast Combo (Milk + Yogurt + Juice)', 'KIT-0001', null, 'Dairy & Chilled', 'Sunrise', $pc, 2.4, 0, 0, 0, ['type' => 'kit']],
            ['Home Delivery Service', 'SRV-0001', null, 'Services', 'Sunrise', $pc, 0.5, 0, 0, 0, ['track_stock' => false]],
        ];

        $byName = [];
        foreach ($products as [$name, $sku, $barcode, $cat, $brand, $unit, $sell, $cost, $reorder, $reorderQty, $extra]) {
            $byName[$name] = Product::create(array_merge([
                'type' => 'simple', 'name' => $name, 'sku' => $sku, 'barcode' => $barcode,
                'category_id' => $cats[$cat]->id, 'brand_id' => $brands[$brand]->id, 'unit_id' => $unit->id,
                'selling_price' => $sell, 'cost_price' => $cost, 'reorder_level' => $reorder, 'reorder_quantity' => $reorderQty,
                'is_featured' => in_array($sku, ['BEV-0001', 'DRY-0001', 'SNK-0003']),
            ], $extra));
        }

        // Variants for the oil (FR-PRD variant type)
        $oil = $byName['Rupchanda Soybean Oil'];
        foreach ([['1 L', 'GRO-0005-1L', '8941400500601', 1.9, 1.65], ['2 L', 'GRO-0005-2L', '8941400500618', 3.75, 3.28], ['5 L', 'GRO-0005-5L', '8941400500625', 9.2, 8.1]] as [$vname, $vsku, $vbar, $vsell, $vcost]) {
            ProductVariant::create(['product_id' => $oil->id, 'name' => $vname, 'sku' => $vsku, 'barcode' => $vbar, 'attribute_values' => ['Size' => $vname], 'selling_price' => $vsell, 'cost_price' => $vcost]);
        }

        // Kit components
        $kit = $byName['Breakfast Combo (Milk + Yogurt + Juice)'];
        $kit->kitComponents()->createMany([
            ['component_product_id' => $byName['Aarong Full Cream Milk 1L']->id, 'qty' => 1],
            ['component_product_id' => $byName['Aarong Sweet Yogurt 500g']->id, 'qty' => 1],
            ['component_product_id' => $byName['Pran Mango Juice 250ml']->id, 'qty' => 2],
        ]);

        // Shelf locations at the main store and the warehouse
        $aisle = 1;
        foreach ($byName as $p) {
            if ($p->type === 'kit' || ! $p->track_stock) {
                continue;
            }
            ProductLocation::create(['product_id' => $p->id, 'store_id' => $main->id, 'type' => 'main', 'aisle' => 'A'.(($aisle % 6) + 1), 'rack' => 'R'.(($aisle % 3) + 1), 'shelf' => 'S'.(($aisle % 4) + 1)]);
            ProductLocation::create(['product_id' => $p->id, 'store_id' => $wh->id, 'type' => 'main', 'aisle' => 'W'.(($aisle % 4) + 1), 'rack' => 'R'.(($aisle % 5) + 1), 'bin' => 'B'.str_pad($aisle, 2, '0', STR_PAD_LEFT)]);
            $aisle++;
        }

        // ---- Opening stock (posted adjustments) ----------------------------------------
        $opening = AdjustmentReason::where('code', 'opening_stock')->first();
        $poster = app(PostAdjustment::class);

        $openingLines = function (Store $store, array $rows) use ($opening, $admin, $poster) {
            $adj = StockAdjustment::create([
                'number' => DocumentNumber::next('adjustment', $store, now()->subDays(40)),
                'store_id' => $store->id, 'adjustment_date' => now()->subDays(40)->toDateString(),
                'reason_id' => $opening->id, 'notes' => 'Opening stock at go-live', 'created_by' => $admin->id,
            ]);
            foreach ($rows as $row) {
                $adj->lines()->create($row);
            }
            $poster->handle($adj, $admin);
        };

        $oilVariants = $oil->variants()->get()->keyBy('name');
        $openingLines($main, [
            ['product_id' => $byName['Coca-Cola 500ml']->id, 'direction' => 'in', 'qty' => 120, 'unit_cost' => 0.26],
            ['product_id' => $byName['Sprite 500ml']->id, 'direction' => 'in', 'qty' => 30, 'unit_cost' => 0.26],
            ['product_id' => $byName['Mum Mineral Water 1L']->id, 'direction' => 'in', 'qty' => 144, 'unit_cost' => 0.14],
            ['product_id' => $byName['Pran Potato Crackers 25g']->id, 'direction' => 'in', 'qty' => 400, 'unit_cost' => 0.07],
            ['product_id' => $byName['Lays Classic 52g']->id, 'direction' => 'in', 'qty' => 18, 'unit_cost' => 0.45],
            ['product_id' => $byName['Nestlé KitKat 4 Finger']->id, 'direction' => 'in', 'qty' => 60, 'unit_cost' => 0.66],
            ['product_id' => $byName['Aarong Full Cream Milk 1L']->id, 'direction' => 'in', 'qty' => 40, 'unit_cost' => 0.8, 'batch_number' => 'MLK-2412A', 'expires_at' => now()->addDays(5)->toDateString()],
            ['product_id' => $byName['Aarong Full Cream Milk 1L']->id, 'direction' => 'in', 'qty' => 60, 'unit_cost' => 0.8, 'batch_number' => 'MLK-2412B', 'expires_at' => now()->addDays(18)->toDateString()],
            ['product_id' => $byName['Aarong Sweet Yogurt 500g']->id, 'direction' => 'in', 'qty' => 24, 'unit_cost' => 1.1, 'batch_number' => 'YOG-2411', 'expires_at' => now()->subDays(2)->toDateString()],
            ['product_id' => $byName['Aarong Sweet Yogurt 500g']->id, 'direction' => 'in', 'qty' => 30, 'unit_cost' => 1.1, 'batch_number' => 'YOG-2412', 'expires_at' => now()->addDays(25)->toDateString()],
            ['product_id' => $byName['Milk Vita Butter 200g']->id, 'direction' => 'in', 'qty' => 15, 'unit_cost' => 1.75, 'batch_number' => 'BTR-2410', 'expires_at' => now()->addDays(90)->toDateString()],
            ['product_id' => $byName['Pran Mango Juice 250ml']->id, 'direction' => 'in', 'qty' => 96, 'unit_cost' => 0.18, 'batch_number' => 'MJ-2409', 'expires_at' => now()->addDays(120)->toDateString()],
            ['product_id' => $byName['Miniket Rice (loose)']->id, 'direction' => 'in', 'qty' => 178.5, 'unit_cost' => 0.68],
            ['product_id' => $byName['Red Lentil (Masoor Dal) 1kg']->id, 'direction' => 'in', 'qty' => 45, 'unit_cost' => 1.18],
            ['product_id' => $byName['Radhuni Turmeric Powder 200g']->id, 'direction' => 'in', 'qty' => 12, 'unit_cost' => 0.52],
            ['product_id' => $byName['Sugar 1kg']->id, 'direction' => 'in', 'qty' => 80, 'unit_cost' => 1.12],
            ['product_id' => $oil->id, 'variant_id' => $oilVariants['1 L']->id, 'direction' => 'in', 'qty' => 30, 'unit_cost' => 1.65],
            ['product_id' => $oil->id, 'variant_id' => $oilVariants['2 L']->id, 'direction' => 'in', 'qty' => 20, 'unit_cost' => 3.28],
            ['product_id' => $oil->id, 'variant_id' => $oilVariants['5 L']->id, 'direction' => 'in', 'qty' => 8, 'unit_cost' => 8.1],
            ['product_id' => $byName['Surf Excel 1kg']->id, 'direction' => 'in', 'qty' => 25, 'unit_cost' => 1.98],
            ['product_id' => $byName['Vim Dishwash Bar 300g']->id, 'direction' => 'in', 'qty' => 60, 'unit_cost' => 0.32],
            ['product_id' => $byName['Lifebuoy Soap 100g']->id, 'direction' => 'in', 'qty' => 96, 'unit_cost' => 0.36],
            ['product_id' => $byName['Pepsodent Toothpaste 150g']->id, 'direction' => 'in', 'qty' => 10, 'unit_cost' => 0.9],
            ['product_id' => $byName['ACI Aerosol 475ml']->id, 'direction' => 'in', 'qty' => 4, 'unit_cost' => 2.7],
        ]);

        $openingLines($wh, [
            ['product_id' => $byName['Coca-Cola 500ml']->id, 'direction' => 'in', 'qty' => 960, 'unit_cost' => 0.26],
            ['product_id' => $byName['Sprite 500ml']->id, 'direction' => 'in', 'qty' => 480, 'unit_cost' => 0.26],
            ['product_id' => $byName['Mum Mineral Water 1L']->id, 'direction' => 'in', 'qty' => 600, 'unit_cost' => 0.14],
            ['product_id' => $byName['Pran Potato Crackers 25g']->id, 'direction' => 'in', 'qty' => 2000, 'unit_cost' => 0.07],
            ['product_id' => $byName['Nestlé KitKat 4 Finger']->id, 'direction' => 'in', 'qty' => 240, 'unit_cost' => 0.64],
            ['product_id' => $byName['Pran Mango Juice 250ml']->id, 'direction' => 'in', 'qty' => 480, 'unit_cost' => 0.17, 'batch_number' => 'MJ-2409', 'expires_at' => now()->addDays(120)->toDateString()],
            ['product_id' => $byName['Red Lentil (Masoor Dal) 1kg']->id, 'direction' => 'in', 'qty' => 300, 'unit_cost' => 1.15],
            ['product_id' => $byName['Sugar 1kg']->id, 'direction' => 'in', 'qty' => 500, 'unit_cost' => 1.1],
            ['product_id' => $byName['Surf Excel 1kg']->id, 'direction' => 'in', 'qty' => 120, 'unit_cost' => 1.95],
            ['product_id' => $byName['Lifebuoy Soap 100g']->id, 'direction' => 'in', 'qty' => 600, 'unit_cost' => 0.35],
            ['product_id' => $byName['Pepsodent Toothpaste 150g']->id, 'direction' => 'in', 'qty' => 150, 'unit_cost' => 0.88],
            ['product_id' => $oil->id, 'variant_id' => $oilVariants['1 L']->id, 'direction' => 'in', 'qty' => 200, 'unit_cost' => 1.62],
            ['product_id' => $oil->id, 'variant_id' => $oilVariants['5 L']->id, 'direction' => 'in', 'qty' => 60, 'unit_cost' => 8],
        ]);

        $openingLines($uttara, [
            ['product_id' => $byName['Coca-Cola 500ml']->id, 'direction' => 'in', 'qty' => 24, 'unit_cost' => 0.26],
            ['product_id' => $byName['Mum Mineral Water 1L']->id, 'direction' => 'in', 'qty' => 36, 'unit_cost' => 0.14],
            ['product_id' => $byName['Pran Potato Crackers 25g']->id, 'direction' => 'in', 'qty' => 150, 'unit_cost' => 0.07],
            ['product_id' => $byName['Sugar 1kg']->id, 'direction' => 'in', 'qty' => 20, 'unit_cost' => 1.12],
            ['product_id' => $byName['Lifebuoy Soap 100g']->id, 'direction' => 'in', 'qty' => 24, 'unit_cost' => 0.36],
        ]);

        // ---- A received purchase, a submitted one and a draft ---------------------------
        $receiver = app(ReceivePurchase::class);

        $pur1 = $this->purchase($suppliers['Transcom Beverages'], $main, now()->subDays(12), [
            [$byName['Coca-Cola 500ml'], 10, $case, 24, 6, 0, 15],
            [$byName['Sprite 500ml'], 5, $case, 24, 6, 0, 15],
        ], $admin);
        $pur1->update(['status' => 'submitted']);
        $receiver->handle($pur1, $admin, $pur1->lines->pluck('qty', 'id')->all(), false, now()->subDays(10)->toDateString());

        $pur2 = $this->purchase($suppliers['Aarong Dairy Wholesale'], $main, now()->subDays(3), [
            [$byName['Aarong Full Cream Milk 1L'], 60, $pc, 1, 0.79, 0, 5, 'MLK-2412C', now()->addDays(12)->toDateString()],
            [$byName['Aarong Sweet Yogurt 500g'], 36, $pc, 1, 1.08, 2, 5, 'YOG-2501', now()->addDays(28)->toDateString()],
        ], $admin);
        $pur2->update(['status' => 'submitted']);
        $receiver->handle($pur2, $admin, [$pur2->lines[0]->id => 60], false, now()->subDays(1)->toDateString()); // partial receipt (GRN)

        $pur3 = $this->purchase($suppliers['Pran-RFL Distribution'], $wh, now()->subDays(1), [
            [$byName['Pran Potato Crackers 25g'], 1000, $pc, 1, 0.07, 0, 15],
            [$byName['Pran Mango Juice 250ml'], 20, $case, 24, 0.17, 0, 15, 'MJ-2501', now()->addDays(150)->toDateString()],
            [$byName['Mum Mineral Water 1L'], 50, $case, 12, 0.13, 0, 15],
        ], $admin);
        $pur3->update(['status' => 'submitted']);

        $this->purchase($suppliers['ACI Consumer Brands'], $main, now(), [
            [$byName['ACI Aerosol 475ml'], 24, $pc, 1, 2.65, 0, 15],
            [$oil, 24, $pc, 0.01, 1.6, 0, 0, null, null, $oilVariants['1 L']->id],
        ], $admin); // stays draft

        // ---- Supplier payment against the received purchase -------------------------------
        app(RecordSupplierPayment::class)->handle($suppliers['Transcom Beverages'], $admin, [
            'store_id' => $main->id, 'payment_date' => now()->subDays(5)->toDateString(), 'method' => 'bank_transfer',
            'reference' => 'TRX-88213', 'amount' => 50, 'notes' => 'Part payment',
        ], [], true);

        // ---- A transfer in transit from the warehouse to Uttara -----------------------------
        $trf = StockTransfer::create([
            'number' => DocumentNumber::next('transfer', $wh, now()->subDay()),
            'from_store_id' => $wh->id, 'to_store_id' => $uttara->id,
            'transfer_date' => now()->subDay()->toDateString(), 'expected_arrival_date' => now()->addDay()->toDateString(),
            'notes' => 'Weekly replenishment', 'created_by' => $admin->id,
        ]);
        $trf->lines()->createMany([
            ['product_id' => $byName['Coca-Cola 500ml']->id, 'qty' => 96],
            ['product_id' => $byName['Pran Potato Crackers 25g']->id, 'qty' => 200],
            ['product_id' => $byName['Sugar 1kg']->id, 'qty' => 40],
            ['product_id' => $byName['Pran Mango Juice 250ml']->id, 'qty' => 48, 'batch_number' => 'MJ-2409'],
        ]);
        app(DispatchTransfer::class)->handle($trf, $admin);

        // A draft transfer request from Uttara to the warehouse (FR-TRF-09)
        $req = StockTransfer::create([
            'number' => DocumentNumber::next('transfer', $wh, now()),
            'from_store_id' => $wh->id, 'to_store_id' => $uttara->id, 'status' => 'requested',
            'transfer_date' => now()->toDateString(), 'notes' => 'Request: running low on soap and water', 'created_by' => $admin->id,
        ]);
        $req->lines()->createMany([
            ['product_id' => $byName['Lifebuoy Soap 100g']->id, 'qty' => 72],
            ['product_id' => $byName['Mum Mineral Water 1L']->id, 'qty' => 120],
        ]);

        // ---- Sales over the last two weeks (and one refund) ----------------------------------
        $seller = app(CompleteSale::class);
        $cashier = User::where('email', 'cashier@corestock24.test')->first();
        $sold = [];
        $menu = [
            [$byName['Coca-Cola 500ml'], [2, 6]], [$byName['Mum Mineral Water 1L'], [1, 4]], [$byName['Pran Potato Crackers 25g'], [5, 20]],
            [$byName['Nestlé KitKat 4 Finger'], [1, 3]], [$byName['Aarong Full Cream Milk 1L'], [1, 3]], [$byName['Sugar 1kg'], [1, 2]],
            [$byName['Lifebuoy Soap 100g'], [1, 4]], [$byName['Miniket Rice (loose)'], [1, 5]], [$byName['Lays Classic 52g'], [1, 2]],
            [$byName['Vim Dishwash Bar 300g'], [1, 2]], [$byName['Pepsodent Toothpaste 150g'], [1, 1]], [$byName['Red Lentil (Masoor Dal) 1kg'], [1, 2]],
        ];
        mt_srand(42);
        for ($day = 14; $day >= 0; $day--) {
            $salesToday = $day === 0 ? 3 : mt_rand(2, 5);
            for ($s = 0; $s < $salesToday; $s++) {
                $lines = [];
                $picked = (array) array_rand($menu, mt_rand(2, 4));
                foreach ($picked as $idx) {
                    [$product, [$min, $max]] = $menu[$idx];
                    $q = $product->sold_by_weight ? mt_rand($min * 10, $max * 10) / 10 : mt_rand($min, $max);
                    $lines[] = ['product_id' => $product->id, 'qty' => $q];
                }
                try {
                    $sold[] = $seller->handle($main, $cashier, $lines, ['sold_at' => now()->subDays($day)->setTime(mt_rand(9, 20), mt_rand(0, 59)), 'customer_name' => 'Walk-in']);
                } catch (StockException) {
                    // demo stock for that product ran out; skip this receipt
                }
            }
        }
        // Kit sale and a sale of the breakfast combo
        $seller->handle($main, $cashier, [['product_id' => $kit->id, 'qty' => 2]], ['customer_name' => 'Walk-in']);
        // Oversold: ACI Aerosol sold beyond stock is not allowed by default; instead sell Lays below its reorder level.
        $seller->handle($main, $cashier, [['product_id' => $byName['Lays Classic 52g']->id, 'qty' => 4]], ['customer_name' => 'Office order']);

        // Refund two bottles from an early sale (restocked)
        $first = $sold[0]->load('lines');
        $line = $first->lines->first();
        app(CompleteRefund::class)->handle($first, $cashier, [$line->id => ['qty' => 1, 'restock' => true]], 1, 'Customer changed mind');

        auth()->logout();
    }

    /** Helper: create a draft purchase with lines. */
    private function purchase(Supplier $supplier, Store $store, $date, array $rows, User $user): Purchase
    {
        $purchase = Purchase::create([
            'number' => DocumentNumber::next('purchase', $store, $date),
            'supplier_id' => $supplier->id, 'store_id' => $store->id,
            'purchase_date' => $date->toDateString(),
            'due_date' => $date->copy()->addDays($supplier->payment_terms_days)->toDateString(),
            'supplier_invoice_number' => 'INV-'.mt_rand(1000, 9999),
            'currency_code' => 'USD', 'exchange_rate_to_base' => 1, 'created_by' => $user->id,
        ]);
        foreach ($rows as $row) {
            [$product, $qty, $unit, $factor, $cost, $disc, $tax] = $row;
            $gross = $qty * $cost;
            $net = $gross * (1 - $disc / 100);
            $purchase->lines()->create([
                'product_id' => $product->id, 'variant_id' => $row[9] ?? null, 'qty' => $qty, 'unit_id' => $unit->id, 'unit_factor' => $factor,
                'unit_cost' => $cost, 'discount_percent' => $disc, 'tax_percent' => $tax, 'line_total' => $net * (1 + $tax / 100),
                'batch_number' => $row[7] ?? null, 'expires_at' => $row[8] ?? null,
            ]);
        }
        $purchase->load('lines');
        $purchase->recalculateTotals();
        $purchase->save();

        return $purchase;
    }
}
