<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedTinyInteger('percent');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // Empty means everything.
            $table->json('kinds')->nullable();
            $table->json('brand_ids')->nullable();
            $table->json('product_ids')->nullable();
            $table->boolean('include_discounted')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
    }
};
