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
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            // Permission keys granted to the role (see App\Models\Role::PERMISSIONS).
            $table->json('permissions')->nullable();
            // Super roles hold every permission, now and later; it cannot be edited or removed (SRS §4).
            $table->boolean('is_super')->default(false);
            // Branch-scoped roles only see their own branch's data (SRS §4 fixed rule).
            $table->boolean('is_branch_scoped')->default(false);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('password')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->after('role_id')->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('branch_id');
        });

        // The six default roles of SRS §4 that belong in the panel; the company edits them from the admin panel.
        $now = now();
        DB::table('roles')->insert([
            ['key' => 'general_manager', 'name' => 'المدير العام', 'permissions' => json_encode([]), 'is_super' => true, 'is_branch_scoped' => false],
            ['key' => 'content_manager', 'name' => 'مدير المحتوى', 'permissions' => json_encode(['catalog.manage', 'imports.manage']), 'is_super' => false, 'is_branch_scoped' => false],
            ['key' => 'branch_staff', 'name' => 'موظف الفرع', 'permissions' => json_encode(['stock.manage']), 'is_super' => false, 'is_branch_scoped' => true],
            ['key' => 'optics_technician', 'name' => 'فني البصريات', 'permissions' => json_encode([]), 'is_super' => false, 'is_branch_scoped' => false],
            ['key' => 'doctor', 'name' => 'الطبيب المتعاون', 'permissions' => json_encode([]), 'is_super' => false, 'is_branch_scoped' => false],
        ] + []);
        DB::table('roles')->update(['created_at' => $now, 'updated_at' => $now]);

        // Everyone who could sign in before keeps full access.
        DB::table('users')->update(['role_id' => DB::table('roles')->where('key', 'general_manager')->value('id')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn('is_active');
        });

        Schema::dropIfExists('roles');
    }
};
