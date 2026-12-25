<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('pages')->insert(['key' => 'about', 'title' => 'من نحن', 'body' => null, 'created_at' => now(), 'updated_at' => now()]);

        // When the customer agreed to us keeping this medical data. Null on rows saved before consent was asked.
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->timestamp('consented_at')->nullable();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->timestamp('rx_consented_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('rx_consented_at');
        });
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropColumn('consented_at');
        });
        DB::table('pages')->where('key', 'about')->delete();
    }
};
