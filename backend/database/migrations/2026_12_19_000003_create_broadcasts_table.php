<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Offers reach a phone only after the customer asks for them (App Store guideline 4.5.4).
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('offers_opt_in')->default(false);
        });

        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 60);
            $table->string('body', 180);
            $table->boolean('opens_sale')->default(true);
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('devices')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcasts');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('offers_opt_in');
        });
    }
};
