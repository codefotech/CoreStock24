<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M3 - Units of measure. Every unit converts to the base unit of its measurement category. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();   // count, weight, volume, length, area, time
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_category_id')->constrained()->restrictOnDelete();
            $table->string('code', 20)->unique();   // pc, kg, g, l ...
            $table->string('name');
            $table->decimal('factor_to_base', 18, 9)->default(1); // 1 unit = factor base units
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
        Schema::dropIfExists('unit_categories');
    }
};
