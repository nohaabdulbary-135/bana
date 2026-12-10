<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Written 2026-12-10. Named after the last migration (not today's date) because earlier files carry later dates
 * and Laravel runs migrations in file-name order: a 2026_12_10 name would run before the customers table exists.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Policy pages the stores require (privacy, terms, returns). Staff edit the text; the keys are fixed.
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('title');
            $table->text('body')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('pages')->insert([
            ['key' => 'privacy', 'title' => 'سياسة الخصوصية', 'body' => null, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'terms', 'title' => 'شروط الاستخدام', 'body' => null, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'returns', 'title' => 'سياسة الاسترجاع والاستبدال', 'body' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // A deleted account keeps an anonymous row only when it has orders (the accounting record stays).
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('deleted_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('deleted_at');
        });
        Schema::dropIfExists('pages');
    }
};
