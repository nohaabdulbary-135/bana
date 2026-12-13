<?php

use Database\Seeders\ShowcaseSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Staging only: deploys run migrations but not seeders, and the client needs sample data to try the app.
        // Never local, tests or production. Numbered after the migrations that create the tables it fills.
        if (app()->environment('staging') || str_contains((string) config('app.url'), '-staging.')) {
            (new ShowcaseSeeder)->run();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The data is removed with `php artisan bana:wipe-demo`.
    }
};
