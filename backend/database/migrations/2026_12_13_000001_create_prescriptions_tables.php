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
        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100)->nullable();
            // Medical data: eye values and PD, encrypted at rest. Null when only a photo was uploaded.
            $table->longText('values')->nullable();
            // Path on the private disk (never public); served only through authorized routes.
            $table->string('image_path')->nullable();
            $table->string('status')->default('pending')->index();
            // The doctor or technician who must review it (SRS §4).
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('prescription_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('decision');
            $table->string('notes', 1000)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Every staff access to medical data or a sensitive operation (SRS §4, §9). Never stores the values themselves.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action')->index();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['subject_type', 'subject_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('prescription_id')->nullable()->after('rx_mode')->constrained()->nullOnDelete();
        });

        // Technicians review everything; doctors only what is assigned to them.
        $grants = ['optics_technician' => ['prescriptions.review', 'prescriptions.review_all'], 'doctor' => ['prescriptions.review']];
        foreach ($grants as $key => $add) {
            $role = DB::table('roles')->where('key', $key)->first();
            if ($role) {
                $permissions = array_values(array_unique([...(json_decode($role->permissions ?? '[]', true) ?: []), ...$add]));
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prescription_id');
        });
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('prescription_reviews');
        Schema::dropIfExists('prescriptions');
    }
};
