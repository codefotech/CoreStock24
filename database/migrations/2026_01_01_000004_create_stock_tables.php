<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M8 + M9 - The stock ledger and everything derived from it.
 *
 * stock_movements is append-only: rows are never updated or deleted.
 * stock_levels is the running balance per product x variant x store.
 * batches hold per-batch quantities for batch / expiry tracked products.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->decimal('on_hand', 18, 4)->default(0);
            $table->decimal('reserved', 18, 4)->default(0);
            $table->decimal('avg_cost', 18, 4)->default(0);
            $table->decimal('reorder_level_override', 18, 4)->nullable();
            $table->timestamp('last_movement_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'variant_id', 'store_id']);
            $table->index(['store_id', 'on_hand']);
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('batch_number', 60);
            $table->date('manufactured_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->decimal('on_hand', 18, 4)->default(0);
            $table->decimal('purchase_price', 18, 4)->nullable();
            $table->decimal('selling_price', 18, 4)->nullable();
            $table->decimal('mrp', 18, 4)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'variant_id', 'store_id', 'batch_number'], 'batches_unique_number');
            $table->index(['store_id', 'expires_at']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            // opening | adjustment | purchase | purchase_return | sale | return | transfer_out | transfer_in
            $table->string('type', 30);
            $table->decimal('qty', 18, 4);              // signed, in the product's stock unit
            $table->decimal('balance_after', 18, 4);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->string('reference_type', 60)->nullable();  // e.g. stock_adjustment
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_number', 60)->nullable();
            $table->string('reason', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['store_id', 'occurred_at']);
            $table->index(['product_id', 'variant_id', 'store_id']);
            $table->index(['reference_type', 'reference_id']);
            $table->index(['type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('batches');
        Schema::dropIfExists('stock_levels');
    }
};
