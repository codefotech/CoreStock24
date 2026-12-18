<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M12, M13, M14 - Purchases (with partial receipts), purchase returns and supplier payments. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('purchase_date');
            $table->date('due_date')->nullable();
            $table->string('supplier_invoice_number', 60)->nullable();
            $table->string('currency_code', 3)->default('BDT');
            $table->decimal('exchange_rate_to_base', 18, 6)->default(1);
            $table->text('notes')->nullable();
            $table->string('attachment_path')->nullable();
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('discount', 18, 4)->default(0);
            $table->decimal('tax', 18, 4)->default(0);
            $table->decimal('total', 18, 4)->default(0);        // in base currency
            $table->decimal('paid', 18, 4)->default(0);
            $table->decimal('returned', 18, 4)->default(0);     // credit from posted returns
            $table->decimal('balance', 18, 4)->default(0);      // total - paid - returned
            // draft | submitted | partially_received | received | partially_paid | paid | cancelled
            $table->string('status', 20)->default('draft');
            $table->boolean('apply_markup_on_receive')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->index(['supplier_id', 'status']);
            $table->index(['store_id', 'purchase_date']);
        });

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->decimal('qty', 18, 4);                       // in purchase unit
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('unit_factor', 18, 4)->default(1);   // purchase unit -> stock unit
            $table->decimal('unit_cost', 18, 4);                 // per purchase unit, document currency
            $table->decimal('discount_percent', 8, 3)->default(0);
            $table->decimal('tax_percent', 8, 3)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);    // after discount + tax, document currency
            $table->string('batch_number', 60)->nullable();
            $table->date('manufactured_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->decimal('batch_selling_price', 18, 4)->nullable();
            $table->decimal('batch_mrp', 18, 4)->nullable();
            $table->decimal('received_qty', 18, 4)->default(0);  // in purchase unit, cumulative
            $table->decimal('returned_qty', 18, 4)->default(0);  // in stock unit, cumulative
            $table->timestamps();
        });

        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();              // GRN number
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->date('received_date');
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_line_id')->constrained()->cascadeOnDelete();
            $table->decimal('qty', 18, 4);                       // purchase unit
            $table->decimal('unit_cost_base', 18, 4);            // landed cost per stock unit, base currency
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('tax', 18, 4)->default(0);
            $table->decimal('total', 18, 4)->default(0);
            $table->string('status', 10)->default('draft');      // draft | posted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_line_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('batch_number', 60)->nullable();
            $table->decimal('qty', 18, 4);                       // stock unit
            $table->decimal('unit_cost', 18, 4);
            $table->decimal('tax_percent', 8, 3)->default(0);
            $table->decimal('line_total', 18, 4)->default(0);
            $table->boolean('deduct_stock')->default(true);
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->date('payment_date');
            $table->string('method', 20);                        // cash | card | upi | bank_transfer | cheque
            $table->string('reference', 80)->nullable();
            $table->decimal('amount', 18, 4);
            $table->decimal('unallocated', 18, 4)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'method', 'reference']);
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_return_lines');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('purchase_receipt_lines');
        Schema::dropIfExists('purchase_receipts');
        Schema::dropIfExists('purchase_lines');
        Schema::dropIfExists('purchases');
    }
};
