<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-currency and per-user language.
 * All amounts in the database stay in the BASE currency (the one with is_base = 1); other currencies are
 * display conversions using exchange_rate = how many units of that currency one base unit buys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->string('code', 3)->primary();          // ISO 4217
            $table->string('name', 60);
            $table->string('symbol', 8);
            $table->unsignedTinyInteger('decimals')->default(2);
            $table->string('symbol_position', 6)->default('before');  // before | after
            $table->decimal('exchange_rate', 18, 8)->default(1);      // units per 1 base unit
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('rate_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->nullable()->after('is_active');
            $table->string('currency_code', 3)->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['locale', 'currency_code']));
        Schema::dropIfExists('currencies');
    }
};
