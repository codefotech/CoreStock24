<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M2 + M4 - Product catalog: tax rules, categories, brands, products, variants, kits, store prices, shelf locations. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('rate_percent', 8, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('tax_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_system')->default(false); // "Uncategorized" cannot be deleted
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('logo_path')->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();      // S-000001
            $table->string('name');
            $table->string('business_name')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('country_code', 2)->default('BD');
            $table->string('gstin', 30)->nullable();
            $table->string('pan', 30)->nullable();
            $table->string('tax_registration_number', 50)->nullable();
            $table->string('default_currency_code', 3)->default('BDT');
            $table->unsignedInteger('payment_terms_days')->default(0);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->default('simple');  // simple | variant | kit
            $table->string('name');
            $table->string('sku', 60)->unique();
            $table->string('barcode', 60)->nullable()->unique();
            $table->string('short_description', 255)->nullable();
            $table->text('description')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();          // stock unit
            $table->foreignId('purchase_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('purchase_unit_factor', 18, 4)->nullable();  // product-specific pack factor (FR-UOM-04)
            $table->string('image_path')->nullable();
            $table->boolean('available_for_sale')->default(true);
            $table->boolean('is_featured')->default(false);
            // Pricing
            $table->decimal('selling_price', 18, 4)->default(0);
            $table->decimal('cost_price', 18, 4)->default(0);
            $table->decimal('mrp', 18, 4)->nullable();
            $table->decimal('markup_percent', 8, 2)->nullable();
            $table->foreignId('tax_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_tax_inclusive')->default(false);
            // Inventory
            $table->boolean('track_stock')->default(true);
            $table->boolean('sold_by_weight')->default(false);
            $table->string('scale_plu', 20)->nullable();
            $table->boolean('track_batches')->default(false);
            $table->boolean('track_expiry')->default(false);
            $table->date('default_expiry_date')->nullable();
            $table->decimal('reorder_level', 18, 4)->default(0);
            $table->decimal('reorder_quantity', 18, 4)->default(0);
            $table->foreignId('preferred_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('supplier_sku', 60)->nullable();
            $table->decimal('last_purchase_cost', 18, 4)->nullable();
            // Compliance
            $table->string('hsn_code', 30)->nullable();
            $table->string('pharmacy_schedule', 30)->nullable();
            $table->string('generic_name')->nullable();
            $table->string('manufacturer')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['name']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name');                          // "Red / Large"
            $table->string('sku', 60)->unique();
            $table->string('barcode', 60)->nullable()->unique();
            $table->json('attribute_values')->nullable();    // {"Color":"Red","Size":"Large"}
            $table->decimal('selling_price', 18, 4)->nullable();
            $table->decimal('cost_price', 18, 4)->nullable();
            $table->decimal('mrp', 18, 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('kit_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('component_product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('component_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->decimal('qty', 18, 4);
            $table->timestamps();
        });

        Schema::create('store_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->decimal('selling_price', 18, 4)->nullable();  // null = inherit
            $table->decimal('cost_price', 18, 4)->nullable();
            $table->decimal('mrp', 18, 4)->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'variant_id', 'store_id']);
        });

        Schema::create('product_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('main');  // main | back | refrigerated | locked | other
            $table->string('aisle', 30)->nullable();
            $table->string('rack', 30)->nullable();
            $table->string('shelf', 30)->nullable();
            $table->string('bin', 30)->nullable();
            $table->timestamps();
            $table->index(['product_id', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_locations');
        Schema::dropIfExists('store_prices');
        Schema::dropIfExists('kit_components');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('tax_rules');
    }
};
