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
        Schema::create('lens_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lens_type_id')->constrained()->cascadeOnDelete();
            $table->decimal('sph_min', 5, 2)->nullable();
            $table->decimal('sph_max', 5, 2)->nullable();
            $table->decimal('cyl_min', 5, 2)->nullable();
            $table->decimal('cyl_max', 5, 2)->nullable();
            $table->unsignedBigInteger('price');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lens_prices');
    }
};
