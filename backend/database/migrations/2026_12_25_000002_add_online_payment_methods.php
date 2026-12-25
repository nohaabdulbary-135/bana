<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KEYS = ['apple_pay', 'mada', 'card', 'tamara', 'tabby'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            // The gateway that takes the payment; empty for money staff receive themselves.
            $table->string('provider')->nullable()->after('name');
        });

        // Off until the merchant account exists and staff switch each one on.
        $names = ['Apple Pay', 'مدى', 'فيزا وماستركارد', 'تمارا', 'تابي'];
        $now = now();
        DB::table('payment_methods')->insert(array_map(fn (string $key, string $name, int $index): array => [
            'key' => $key, 'name' => $name, 'provider' => 'tap', 'fulfillment' => null, 'deposit_percent' => 0,
            'sort_order' => 10 + $index, 'is_active' => false, 'created_at' => $now, 'updated_at' => $now,
        ], self::KEYS, $names, array_keys(self::KEYS)));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('payment_methods')->whereIn('key', self::KEYS)->delete();
        Schema::table('payment_methods', fn (Blueprint $table) => $table->dropColumn('provider'));
    }
};
