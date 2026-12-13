<?php

use App\Models\Product;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The demo prices were a hundred times too high for SAR; every old value is at least this. */
    private const TOO_HIGH = 100000;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Staging only, and only demo rows still carrying an old value: prices edited in the panel are lower and stay.
        if (! app()->environment('staging') && ! str_contains((string) config('app.url'), '-staging.')) {
            return;
        }

        $variants = DB::table('product_variants')->whereIn('product_id', Product::query()->whereIn('slug', CatalogSeeder::demoSlugs())->select('id'));
        $this->divide($variants, 'price');
        $this->divide($variants, 'compare_at_price');

        $types = DB::table('lens_types')->whereIn('slug', ['no-prescription', 'single-vision', 'progressive', 'reading', 'blue-light'])->pluck('id');
        $this->divide(DB::table('lens_prices')->whereIn('lens_type_id', $types), 'price');

        $this->divide(DB::table('lens_addons')->whereIn('slug', [
            'anti-reflective', 'blue-filter', 'scratch-resistant', 'thickness-156', 'thickness-161', 'thickness-167', 'tint-none', 'photochromic', 'sun-tint',
        ]), 'price');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Demo data: nothing worth restoring.
    }

    private function divide(Builder $query, string $column): void
    {
        (clone $query)->where($column, '>=', self::TOO_HIGH)->update([$column => DB::raw("{$column} / 100")]);
    }
};
