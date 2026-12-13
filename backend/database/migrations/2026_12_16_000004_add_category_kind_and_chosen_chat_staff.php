<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Written 2026-12-13; numbered after the migrations that create these tables, some of which carry later dates.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // audience (men, women, kids) is picked first in the app, type (optical, sun) after it.
        Schema::table('categories', function (Blueprint $table) {
            $table->string('kind', 20)->default('audience')->after('slug');
        });
        DB::table('categories')->whereIn('slug', ['optical', 'sun'])->update(['kind' => 'type']);

        // The doctor or technician the customer chose; one thread per choice (null = whoever is available).
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('staff_id')->nullable()->after('topic')->constrained('users')->nullOnDelete();
        });
        Schema::table('conversations', function (Blueprint $table) {
            // The new index first: MariaDB needs one starting with customer_id for its foreign key at all times.
            $table->unique(['customer_id', 'topic', 'staff_id']);
            $table->dropUnique(['customer_id', 'topic']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unique(['customer_id', 'topic']);
            $table->dropUnique(['customer_id', 'topic', 'staff_id']);
            $table->dropConstrainedForeignId('staff_id');
        });
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
