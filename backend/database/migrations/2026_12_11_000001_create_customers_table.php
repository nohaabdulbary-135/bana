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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            // E.164 without spaces, e.g. +966501234567 (see Customer::normalizePhone).
            $table->string('phone')->unique();
            $table->string('name')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->index();
            // Never the code itself: only its hash is stored (SRS §8).
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            // Nullable on purpose: MariaDB gives the first NOT NULL timestamp ON UPDATE CURRENT_TIMESTAMP,
            // which would silently reset the expiry on every wrong attempt. The app always sets it.
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50)->nullable();
            $table->string('city', 100);
            $table->string('district', 100)->nullable();
            $table->string('street');
            $table->string('notes', 500)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('customers');
    }
};
