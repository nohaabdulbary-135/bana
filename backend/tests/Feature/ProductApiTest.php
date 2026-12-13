<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A listable product with one active variant at the given price.
 *
 * @param  array<string, mixed>  $attributes
 */
function listableProduct(int $price, array $attributes = []): Product
{
    $product = Product::factory()->create($attributes);
    ProductVariant::factory()->for($product)->create(['price' => $price]);

    return $product;
}

it('lists only listable products, newest first, in the paginated shape', function () {
    $old = listableProduct(2000000, ['created_at' => now()->subDay()]);
    $new = listableProduct(3000000);
    Product::factory()->inactive()->has(ProductVariant::factory(), 'variants')->create();
    Product::factory()->for(Brand::factory()->inactive())->has(ProductVariant::factory(), 'variants')->create();
    Product::factory()->has(ProductVariant::factory()->state(['is_active' => false]), 'variants')->create();
    Product::factory()->create();

    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'slug', 'price', 'variants']], 'links', 'meta' => ['current_page', 'last_page', 'per_page', 'total']])
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('data.0.slug', $new->slug)
        ->assertJsonPath('data.1.slug', $old->slug);
});

it('filters by category, brand, shape and search', function () {
    $category = Category::factory()->create(['slug' => 'sun']);
    $inCategory = listableProduct(1000000, ['name' => 'Aviator Gold', 'shape' => 'aviator']);
    $inCategory->categories()->attach($category);
    $other = listableProduct(1000000, ['name' => 'Round Black', 'shape' => 'round']);

    $slugs = fn (string $query): array => collect($this->getJson('/api/v1/products?'.$query)->assertOk()->json('data'))->pluck('slug')->all();

    expect($slugs('category=sun'))->toBe([$inCategory->slug])
        ->and($slugs('brand='.$other->brand->slug))->toBe([$other->slug])
        ->and($slugs('shape=round'))->toBe([$other->slug])
        ->and($slugs('q=aviator'))->toBe([$inCategory->slug])
        ->and($slugs('q='.urlencode($other->brand->name)))->toContain($other->slug)
        ->and($slugs('category=missing'))->toBe([]);
});

it('sorts by the cheapest active variant price', function () {
    $mid = listableProduct(2000000);
    $cheap = listableProduct(1000000);
    $expensive = listableProduct(3000000);
    // An inactive cheaper variant must not count.
    ProductVariant::factory()->for($expensive)->create(['price' => 100, 'is_active' => false]);

    $slugs = fn (string $sort): array => collect($this->getJson('/api/v1/products?sort='.$sort)->assertOk()->json('data'))->pluck('slug')->all();

    expect($slugs('price_asc'))->toBe([$cheap->slug, $mid->slug, $expensive->slug])
        ->and($slugs('price_desc'))->toBe([$expensive->slug, $mid->slug, $cheap->slug]);
});

it('paginates with per_page and validates the query', function () {
    foreach (range(1, 3) as $i) {
        listableProduct(1000000 * $i);
    }

    $this->getJson('/api/v1/products?per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.last_page', 2);

    $this->getJson('/api/v1/products?sort=cheap')->assertUnprocessable()->assertJsonValidationErrors('sort');
    $this->getJson('/api/v1/products?per_page=51')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    $this->getJson('/api/v1/products?shape=star')->assertUnprocessable()->assertJsonValidationErrors('shape');
});

it('shows a product page with details, active categories and variants, and related products', function () {
    $category = Category::factory()->create();
    $hidden = Category::factory()->create(['is_active' => false]);
    $product = listableProduct(1850000, ['description' => 'وصف', 'shape' => 'round', 'material' => 'metal', 'lens_width' => 50, 'bridge_width' => 20, 'temple_length' => 145]);
    $product->categories()->attach([$category->id, $hidden->id]);
    ProductVariant::factory()->for($product)->create(['is_active' => false]);
    $related = listableProduct(1000000);
    $related->categories()->attach($category);
    listableProduct(1000000);

    $this->getJson('/api/v1/products/'.$product->slug)
        ->assertOk()
        ->assertJsonPath('data.slug', $product->slug)
        ->assertJsonPath('data.price', 1850000)
        ->assertJsonPath('data.description', 'وصف')
        ->assertJsonPath('data.shape', 'round')
        ->assertJsonPath('data.material', 'metal')
        ->assertJsonPath('data.size', ['lens_width' => 50, 'bridge_width' => 20, 'temple_length' => 145])
        ->assertJsonPath('data.brand.tagline', $product->brand->tagline)
        ->assertJsonPath('data.brand.logo_url', null)
        ->assertJsonPath('data.categories', [['id' => $category->id, 'name' => $category->name, 'slug' => $category->slug, 'icon' => null, 'kind' => 'audience']])
        ->assertJsonCount(1, 'data.variants')
        ->assertJsonCount(1, 'data.related')
        ->assertJsonPath('data.related.0.slug', $related->slug);
});

it('returns 404 for unknown, inactive or unlisted products', function () {
    $inactive = Product::factory()->inactive()->has(ProductVariant::factory(), 'variants')->create();
    $noVariants = Product::factory()->create();

    $this->getJson('/api/v1/products/nope')->assertNotFound();
    $this->getJson('/api/v1/products/'.$inactive->slug)->assertNotFound();
    $this->getJson('/api/v1/products/'.$noVariants->slug)->assertNotFound();
});

it('builds image URLs from the host the client used, not APP_URL', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create(['image_path' => 'products/01.png']);
    config(['app.url' => 'http://localhost:8000']);

    $this->getJson("http://192.168.0.50:8001/api/v1/products/{$product->slug}")
        ->assertOk()
        ->assertJsonPath('data.variants.0.image_url', 'http://192.168.0.50:8001/storage/products/01.png');
});
