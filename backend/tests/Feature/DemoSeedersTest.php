<?php

use App\Models\BranchStock;
use App\Models\Category;
use App\Models\LensAddon;
use App\Models\LensType;
use App\Models\Product;
use App\Models\ProductVariant;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LensSeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('gives every frame category frames and every color stock in every branch', function () {
    $this->seed([CatalogSeeder::class, StockSeeder::class]);

    // Lens and accessory types get their samples from ShowcaseSeeder.
    expect(Category::whereIn('kind', ['audience', 'type'])->get()->every(fn (Category $category) => Product::listable()->whereHas('categories', fn ($q) => $q->whereKey($category->id))->exists()))->toBeTrue()
        ->and(ProductVariant::count())->toBeGreaterThan(13)
        ->and(BranchStock::count())->toBe(ProductVariant::count() * 3)
        ->and(BranchStock::where('quantity', '<=', 0)->count())->toBe(0);
});

it('can be re-run without duplicating rows', function () {
    $this->seed([CatalogSeeder::class, StockSeeder::class]);
    $products = Product::count();
    $stock = BranchStock::count();

    $this->seed([CatalogSeeder::class, StockSeeder::class]);

    expect(Product::count())->toBe($products)->and(BranchStock::count())->toBe($stock);
});

it('writes lens copy in simplified standard Arabic, not dialect', function () {
    $this->seed(LensSeeder::class);

    $copy = LensType::pluck('description')->merge(LensType::pluck('name'))->merge(LensAddon::pluck('description'))->merge(LensAddon::pluck('name'))->implode(' ');

    foreach (['تشتي', 'ذلحين', 'بس؟', 'يجيك', 'مافيش', 'بعدين', 'هذي', 'برّع', 'جوّا', 'تشوف'] as $dialect) {
        expect($copy)->not->toContain($dialect);
    }
});
