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
        Schema::table('users', function (Blueprint $table) {
            // Where WhatsApp order alerts go; optional.
            $table->string('phone', 20)->nullable()->after('email');
        });

        Schema::table('orders', function (Blueprint $table) {
            // When staff were last reminded that the order is still waiting for confirmation.
            $table->timestamp('reminded_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('phone'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('reminded_at'));
    }
};
