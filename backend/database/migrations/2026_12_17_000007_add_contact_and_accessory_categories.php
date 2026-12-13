<?php

use Database\Seeders\ShowcaseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The store's sections inside contact lenses and accessories; editable in the panel like any category. */
    private const CATEGORIES = [
        ['slug' => 'lens-medical-clear', 'name' => 'طبية شفافة', 'kind' => 'contact', 'icon' => 'lens-clear', 'sort_order' => 1],
        ['slug' => 'lens-medical-color', 'name' => 'طبية ملونة', 'kind' => 'contact', 'icon' => 'lens-color', 'sort_order' => 2],
        ['slug' => 'lens-cosmetic', 'name' => 'ملونة تجميلية', 'kind' => 'contact', 'icon' => 'lens-cosmetic', 'sort_order' => 3],
        ['slug' => 'solutions', 'name' => 'المحاليل', 'kind' => 'accessory', 'icon' => 'solution', 'sort_order' => 1],
        ['slug' => 'lens-cases', 'name' => 'العلب والملحقات', 'kind' => 'accessory', 'icon' => 'case', 'sort_order' => 2],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::CATEGORIES as $category) {
            DB::table('categories')->insertOrIgnore([...$category, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Staging only: file the sample products under the new types and add the newer samples.
        if (app()->environment('staging') || str_contains((string) config('app.url'), '-staging.')) {
            app(ShowcaseSeeder::class)->run();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('categories')->whereIn('slug', array_column(self::CATEGORIES, 'slug'))->delete();
    }
};
