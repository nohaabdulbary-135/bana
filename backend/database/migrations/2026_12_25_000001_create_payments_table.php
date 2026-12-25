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
        // One row per amount received or given back, so an order can be paid in parts and in different ways.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // payment | refund. The amount is always positive, in the order's currency.
            $table->string('type')->default('payment');
            $table->unsignedBigInteger('amount');
            $table->string('method');
            // Only `paid` rows count. Online payments start as `pending` until the provider confirms them.
            $table->string('status')->default('paid');
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            // The staff member who recorded it; empty for online payments.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            // The same provider payment can never be counted twice.
            $table->unique(['provider', 'provider_reference']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
