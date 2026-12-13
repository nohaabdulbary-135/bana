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
        // A lens origin costs differently per lens type; a missing row means the addon's own price.
        Schema::create('lens_addon_type_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lens_addon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lens_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price');
            $table->timestamps();
            $table->unique(['lens_addon_id', 'lens_type_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lens_addon_type_prices');
    }
};
