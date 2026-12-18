<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M1 - Store / warehouse master. Stock is always held per store. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();         // MAIN, 001 ... used in document numbers
            $table->string('name');
            $table->string('store_type', 20)->default('retail'); // retail | restaurant | warehouse
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('country_code', 2)->default('BD');
            $table->boolean('enforce_shifts')->default(false);
            $table->decimal('discount_threshold_percent', 8, 2)->default(0);
            $table->boolean('tax_inclusive_pricing')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
