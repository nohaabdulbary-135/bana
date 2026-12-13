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
        // Contact lenses and accessories share the catalog with frames, so stock, orders and Excel sync (by SKU) work as they are.
        Schema::table('products', function (Blueprint $table) {
            $table->string('kind', 16)->default('frame')->index()->after('id');
            $table->string('wear_period', 16)->nullable();
            $table->string('lens_design', 16)->nullable();
            $table->unsignedSmallInteger('pack_size')->nullable();
        });

        // A contact lens power is its own variant: own SKU and stock, the way the accounting system codes it.
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('sph', 5, 2)->nullable();
            $table->decimal('cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('axis')->nullable();
            $table->decimal('add_power', 4, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['sph', 'cyl', 'axis', 'add_power']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'wear_period', 'lens_design', 'pack_size']);
        });
    }
};
