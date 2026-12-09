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
        // One ongoing thread per customer with the optics team (SRS §7). Created on the first message.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            // The doctor or technician handling it; a doctor only sees the threads assigned to them (SRS §4).
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            // customer | staff
            $table->string('sender');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Chats can contain medical details: treated as private, never logged.
            $table->text('body')->nullable();
            // Private disk, served only to the thread's customer or an authorized staff member.
            $table->string('image_path')->nullable();
            // When the other side opened it.
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['conversation_id', 'id']);
        });

        $grants = ['optics_technician' => ['chat.reply', 'chat.reply_all'], 'doctor' => ['chat.reply']];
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
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
