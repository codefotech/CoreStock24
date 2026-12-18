<?php

namespace Database\Seeders;

use App\Models\AdjustmentReason;
use App\Models\Category;
use App\Models\ReturnReason;
use App\Models\Role;
use App\Models\Store;
use App\Models\TaxRule;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/** Data every installation needs: roles, the admin user, a default store, units, reasons. */
class BaseSeeder extends Seeder
{
    public function run(): void
    {
        // Currencies: USD is the base; rates are illustrative, edit them under Administration -> Currencies.
        foreach ([
            ['USD', 'US Dollar', '$', 2, 'before', 1, true],
            ['EUR', 'Euro', '€', 2, 'before', 0.92], ['GBP', 'British Pound', '£', 2, 'before', 0.79],
            ['CAD', 'Canadian Dollar', 'CA$', 2, 'before', 1.36], ['AUD', 'Australian Dollar', 'A$', 2, 'before', 1.52],
            ['JPY', 'Japanese Yen', '¥', 0, 'before', 150], ['KRW', 'South Korean Won', '₩', 0, 'before', 1350],
            ['INR', 'Indian Rupee', '₹', 2, 'before', 84], ['BDT', 'Bangladeshi Taka', '৳', 2, 'before', 120],
            ['SAR', 'Saudi Riyal', 'ر.س', 2, 'after', 3.75], ['AED', 'UAE Dirham', 'د.إ', 2, 'after', 3.67],
            ['BRL', 'Brazilian Real', 'R$', 2, 'before', 5.5], ['DKK', 'Danish Krone', 'kr.', 2, 'after', 6.9],
            ['CNY', 'Chinese Yuan', '¥', 2, 'before', 7.2], ['MXN', 'Mexican Peso', 'MX$', 2, 'before', 18],
        ] as $c) {
            \App\Models\Currency::firstOrCreate(['code' => $c[0]], [
                'name' => $c[1], 'symbol' => $c[2], 'decimals' => $c[3], 'symbol_position' => $c[4],
                'exchange_rate' => $c[5], 'is_base' => $c[6] ?? false, 'is_active' => true, 'rate_updated_at' => now(),
            ]);
        }

        // Roles (SRS 3.2 templates)
        foreach (Permissions::roleTemplates() as $slug => $tpl) {
            Role::updateOrCreate(['slug' => $slug], [
                'name' => $tpl['name'],
                'permissions' => $tpl['permissions'],
                'all_stores' => $tpl['all_stores'],
                'is_system' => true,
            ]);
        }

        // Default store
        $main = Store::firstOrCreate(['code' => 'MAIN'], [
            'name' => 'Main Store',
            'store_type' => 'retail',
            'city' => 'Dhaka',
            'country_code' => 'BD',
            'is_active' => true,
            'is_default' => true,
        ]);

        // Admin user
        $admin = User::firstOrCreate(['email' => 'admin@corestock24.test'], [
            'name' => 'Administrator',
            'password' => 'password',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'current_store_id' => $main->id,
            'is_active' => true,
        ]);
        $admin->stores()->syncWithoutDetaching([$main->id]);

        // Units of measure (SRS 4.3)
        $units = [
            'count' => ['Count', [['pc', 'Piece', 1, true], ['dz', 'Dozen', 12], ['box', 'Box', 1], ['case', 'Case', 1], ['pack', 'Pack', 1]]],
            'weight' => ['Weight', [['kg', 'Kilogram', 1, true], ['g', 'Gram', 0.001], ['mg', 'Milligram', 0.000001], ['lb', 'Pound', 0.45359237], ['oz', 'Ounce', 0.028349523], ['ton', 'Tonne', 1000]]],
            'volume' => ['Volume', [['l', 'Litre', 1, true], ['ml', 'Millilitre', 0.001], ['gal', 'US gallon', 3.785411784], ['floz', 'Fluid ounce', 0.0295735296]]],
            'length' => ['Length', [['m', 'Metre', 1, true], ['cm', 'Centimetre', 0.01], ['mm', 'Millimetre', 0.001], ['in', 'Inch', 0.0254], ['ft', 'Foot', 0.3048], ['yd', 'Yard', 0.9144]]],
            'area' => ['Area', [['sqm', 'Square metre', 1, true], ['sqft', 'Square foot', 0.09290304]]],
            'time' => ['Time', [['hr', 'Hour', 1, true], ['min', 'Minute', 1 / 60], ['day', 'Day', 24]]],
        ];
        foreach ($units as $code => [$name, $list]) {
            $cat = UnitCategory::firstOrCreate(['code' => $code], ['name' => $name]);
            foreach ($list as $u) {
                Unit::firstOrCreate(['code' => $u[0]], [
                    'unit_category_id' => $cat->id,
                    'name' => $u[1],
                    'factor_to_base' => $u[2],
                    'is_base' => $u[3] ?? false,
                ]);
            }
        }

        // Tax rules
        foreach ([['Standard VAT 15%', 15], ['Reduced VAT 5%', 5], ['Zero rated', 0]] as [$name, $rate]) {
            TaxRule::firstOrCreate(['name' => $name], ['rate_percent' => $rate]);
        }

        // System category (FR-CAT-02)
        Category::firstOrCreate(['slug' => 'uncategorized'], ['name' => 'Uncategorized', 'is_system' => true, 'sort_order' => 999]);

        // Adjustment reasons (SRS 4.5)
        $reasons = [
            ['physical_count', 'Physical stock count correction', 'both'],
            ['damaged', 'Damaged goods', 'out'],
            ['expired', 'Expired goods', 'out'],
            ['theft', 'Theft / shrinkage', 'out'],
            ['sample', 'Sample / testing', 'out'],
            ['internal_use', 'Internal use', 'out'],
            ['donation', 'Donation', 'out'],
            ['data_entry_error', 'Data entry correction', 'both'],
            ['opening_stock', 'Opening stock entry', 'in'],
            ['other', 'Other', 'both'],
        ];
        foreach ($reasons as $i => [$code, $name, $dir]) {
            AdjustmentReason::firstOrCreate(['code' => $code], ['name' => $name, 'direction' => $dir, 'sort_order' => $i + 1]);
        }

        // Return reasons (SRS 4.15)
        $returnReasons = [
            ['changed_mind', 'Customer changed mind', true],
            ['wrong_item', 'Wrong item sold', true],
            ['wrong_size', 'Wrong size / variant', true],
            ['defective', 'Defective / not working', false],
            ['damaged_transit', 'Damaged in transit', false],
            ['expired', 'Expired product', false],
            ['pricing_dispute', 'Pricing dispute', true],
            ['duplicate_billing', 'Duplicate billing', true],
            ['exchange', 'Exchange', true],
            ['other', 'Other', true],
        ];
        foreach ($returnReasons as $i => [$code, $name, $restock]) {
            ReturnReason::firstOrCreate(['code' => $code], ['name' => $name, 'restocks_by_default' => $restock, 'sort_order' => $i + 1]);
        }
    }
}
