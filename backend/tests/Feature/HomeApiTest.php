<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('returns brands, categories and new arrivals with the lowest variant price', function () {
    $category = Category::factory()->create();
    $product = Product::factory()->create();
    $product->categories()->attach($category);
    ProductVariant::factory()->for($product)->create(['price' => 3000000, 'sort_order' => 1]);
    ProductVariant::factory()->for($product)->create(['price' => 1850000, 'sort_order' => 0]);

    $this->getJson('/api/v1/home')
        ->assertOk()
        ->assertJsonPath('data.currency.code', config('bana.currency.code'))
        ->assertJsonCount(1, 'data.brands')
        ->assertJsonPath('data.categories.0.slug', $category->slug)
        ->assertJsonPath('data.new_arrivals.0.slug', $product->slug)
        ->assertJsonPath('data.new_arrivals.0.price', 1850000)
        ->assertJsonPath('data.new_arrivals.0.category_slugs', [$category->slug])
        ->assertJsonCount(2, 'data.new_arrivals.0.variants');
});

it('hides inactive brands and products, and categories without visible products', function () {
    $inactiveBrand = Brand::factory()->inactive()->create();
    ProductVariant::factory()->for(Product::factory()->for($inactiveBrand))->create();
    ProductVariant::factory()->for(Product::factory()->inactive())->create();
    Category::factory()->create();

    $this->getJson('/api/v1/home')
        ->assertOk()
        ->assertJsonMissing(['slug' => $inactiveBrand->slug])
        ->assertJsonCount(0, 'data.categories')
        ->assertJsonCount(0, 'data.new_arrivals');
});

it('seeds the demo catalog idempotently with public product images', function () {
    Storage::fake('public');

    $this->seed(CatalogSeeder::class);
    $this->seed(CatalogSeeder::class);

    expect(Brand::count())->toBe(4)
        ->and(Product::count())->toBe(10)
        ->and(ProductVariant::whereNotNull('image_path')->count())->toBe(10);
    Storage::disk('public')->assertExists('products/01.png');

    $this->getJson('/api/v1/home')
        ->assertOk()
        ->assertJsonCount(10, 'data.new_arrivals')
        ->assertJsonMissing(['slug' => 'kids']);
});
