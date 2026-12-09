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
        // The offer shown at the top of the app home. The client edits it from the panel (no developer needed).
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('eyebrow')->nullable();
            $table->string('title');
            $table->string('button_label')->nullable();
            $table->string('image_path')->nullable();
            // none | sale | category | brand | product | store: where a tap on the banner or its button goes.
            $table->string('target_type')->default('sale');
            $table->string('target_value')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['customer_id', 'product_id']);
        });

        // One thread per customer and topic: the technician's and the doctor's (SRS §7).
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('topic', 20)->default('technician')->after('customer_id');
            // The composite index also serves the customer_id foreign key, so the old unique can go next.
            $table->unique(['customer_id', 'topic']);
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['customer_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unique(['customer_id']);
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'topic']);
            $table->dropColumn('topic');
        });
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('banners');
    }
};
