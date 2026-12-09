<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Saudi riyal as the starting base currency (SRS §6); the company edits it from the admin panel.
     * Skipped when a base currency already exists, so an environment that was set up by hand keeps its choice.
     */
    public function up(): void
    {
        if (DB::table('currencies')->where('is_base', true)->exists() || DB::table('currencies')->where('code', 'SAR')->exists()) {
            return;
        }

        DB::table('currencies')->insert([
            'code' => 'SAR', 'name' => 'ريال سعودي', 'decimals' => 2, 'exchange_rate' => 1, 'rounding' => 1,
            'is_base' => true, 'is_active' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('currencies')->where('code', 'SAR')->where('is_base', true)->delete();
    }
};
