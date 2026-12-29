<?php

use App\Filament\Support\CatalogSheetImporter;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function queriesFor(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

it('asks the database the same number of questions however many products there are', function (string $url) {
    $branch = Branch::factory()->create();
    $category = Category::factory()->create();
    $add = function (int $count) use ($branch, $category): void {
        Product::factory()->count($count)->create()->each(function (Product $product) use ($branch, $category): void {
            $product->categories()->attach($category);
            ProductVariant::factory()->count(2)->for($product)->create()
                ->each(fn (ProductVariant $variant) => BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id]));
        });
    };

    $add(2);
    $few = queriesFor(fn () => $this->getJson($url)->assertOk());
    $add(15);
    $this->app['request']->attributes->remove('discounts');

    expect(queriesFor(fn () => $this->getJson($url)->assertOk()))->toBeLessThanOrEqual($few);
})->with(['/api/v1/home', '/api/v1/products', '/api/v1/products?sort=price_asc']);

it('saves a large stock file in a few steps, adding and changing', function () {
    $branches = Branch::factory()->count(3)->create();
    $variants = ProductVariant::factory()->count(20)->create();
    $old = BranchStock::factory()->create(['product_variant_id' => $variants[0]->id, 'branch_id' => $branches[0]->id, 'quantity' => 1]);

    $rows = ['sku,الفرع,الكمية'];
    foreach ($variants as $variant) {
        foreach ($branches as $branch) {
            $rows[] = "{$variant->sku},{$branch->name},7";
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'stock').'.csv';
    file_put_contents($path, implode("\n", $rows));

    $importer = app(CatalogSheetImporter::class);
    $plan = $importer->analyze('stock', $path, 'csv');

    expect($plan['created'])->toBe(59)->and($plan['updated'])->toBe(1)
        ->and(queriesFor(fn () => $importer->apply($plan, 'stock.csv', null)))->toBeLessThan(10)
        ->and(BranchStock::count())->toBe(60)->and(BranchStock::where('quantity', 7)->count())->toBe(60)
        ->and($old->refresh()->quantity)->toBe(7)
        ->and(BranchStock::whereNull('created_at')->orWhereNull('updated_at')->exists())->toBeFalse();
});
