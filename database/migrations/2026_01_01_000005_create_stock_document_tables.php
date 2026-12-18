<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M5, M6, M7 - Stock adjustments, stock takes (reconciliation) and stock transfers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adjustment_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('direction', 10)->default('both'); // in | out | both (typical direction, informational)
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('adjustment_date');
            $table->foreignId('reason_id')->nullable()->constrained('adjustment_reasons')->nullOnDelete();
            $table->string('reason_text')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 10)->default('draft'); // draft | posted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'status', 'adjustment_date']);
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('direction', 3);               // in | out
            $table->decimal('qty', 18, 4);                // always positive
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->string('batch_number', 60)->nullable();
            $table->date('expires_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_takes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('take_date');
            $table->string('name')->nullable();
            $table->text('notes')->nullable();
            $table->string('scope_type', 20)->default('full');   // full | category | location
            $table->foreignId('scope_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('scope_location', 60)->nullable();    // aisle/rack filter text
            $table->string('status', 10)->default('draft');      // draft | posted | cancelled
            $table->string('uncounted_policy', 20)->default('unchanged'); // unchanged | zero
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'status']);
        });

        Schema::create('stock_take_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_take_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('location', 120)->nullable();
            $table->decimal('expected_qty', 18, 4)->default(0);  // frozen when the line was added
            $table->decimal('counted_qty', 18, 4)->nullable();   // null = not counted yet
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->string('notes')->nullable();
            $table->timestamp('snapshot_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('from_store_id')->constrained('stores')->restrictOnDelete();
            $table->foreignId('to_store_id')->constrained('stores')->restrictOnDelete();
            $table->date('transfer_date');
            $table->date('expected_arrival_date')->nullable();
            $table->text('notes')->nullable();
            // requested | draft | in_transit | received | cancelled
            $table->string('status', 12)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->index(['from_store_id', 'status']);
            $table->index(['to_store_id', 'status']);
        });

        Schema::create('stock_transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('batch_number', 60)->nullable();
            $table->decimal('qty', 18, 4);
            $table->decimal('received_qty', 18, 4)->nullable();
            $table->decimal('returned_qty', 18, 4)->default(0);
            $table->decimal('written_off_qty', 18, 4)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);   // source avg cost at dispatch
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_lines');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('stock_take_lines');
        Schema::dropIfExists('stock_takes');
        Schema::dropIfExists('stock_adjustment_lines');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('adjustment_reasons');
    }
};
