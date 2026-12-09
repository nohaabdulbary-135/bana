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
        // Payment methods are settings (SRS §1, §6): staff switch them on or off from the panel.
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            // Which fulfillment it fits: delivery, pickup or any (null).
            $table->string('fulfillment')->nullable();
            // Share of the total paid up front, in percent. 0 = everything is paid on receipt.
            $table->unsignedTinyInteger('deposit_percent')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('payment_methods')->insert([
            ['key' => 'cash_on_delivery', 'name' => 'الدفع نقدًا عند التوصيل', 'fulfillment' => 'delivery', 'deposit_percent' => 0, 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'pay_at_branch', 'name' => 'الدفع عند الاستلام من الفرع', 'fulfillment' => 'pickup', 'deposit_percent' => 0, 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'deposit', 'name' => 'عربون والباقي عند الاستلام', 'fulfillment' => null, 'deposit_percent' => 20, 'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('pending')->index();
            $table->string('fulfillment');
            // The branch that prepares the order: the pickup branch, or the one holding the stock for a delivery.
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            // Frozen copy of the delivery address at order time.
            $table->json('address')->nullable();
            $table->string('payment_method');
            $table->unsignedTinyInteger('deposit_percent')->default(0);
            $table->string('currency_code', 3);
            $table->unsignedTinyInteger('currency_decimals');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('deposit_amount')->default(0);
            // True when any lens price is a "from" price: staff confirm the final price.
            $table->boolean('is_estimated')->default(false);
            $table->string('notes', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            // Frozen copies: the catalog can change after the order (SRS §9).
            $table->string('product_name');
            $table->string('brand_name')->nullable();
            $table->string('sku');
            $table->string('color_name');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('frame_price');
            $table->string('lens_name')->nullable();
            $table->unsignedBigInteger('lens_price')->default(0);
            $table->json('addons')->nullable();
            $table->unsignedBigInteger('addons_price')->default(0);
            $table->boolean('is_estimated')->default(false);
            // none | later (the optician follows up) | manual (values typed in the app).
            $table->string('rx_mode')->default('none');
            // Medical data: encrypted at rest, never logged, never sent back to the customer app or shown on the order screen.
            $table->longText('prescription')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['product_variant_id', 'branch_id', 'released_at']);
        });

        // Branch staff prepare their branch's orders.
        $role = DB::table('roles')->where('key', 'branch_staff')->first();
        if ($role) {
            $permissions = array_values(array_unique([...(json_decode($role->permissions ?? '[]', true) ?: []), 'orders.manage']));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_holds');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('payment_methods');
    }
};
