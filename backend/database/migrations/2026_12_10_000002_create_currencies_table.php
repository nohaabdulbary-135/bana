<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('name');
            // Digits after the decimal point; prices are stored as integers in the smallest unit (SRS §9).
            $table->unsignedTinyInteger('decimals')->default(2);
            // Units of this currency per 1 unit of the base currency (the base itself is 1).
            $table->decimal('exchange_rate', 16, 6)->default(1);
            // Converted prices are rounded to the nearest multiple of this many whole units (SRS §9).
            $table->unsignedInteger('rounding')->default(1);
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};
