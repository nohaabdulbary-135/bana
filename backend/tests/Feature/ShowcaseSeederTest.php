<?php

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\LensAddon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LensSeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('adds sample data once, shows it in the app, and wipe-demo takes it all back', function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed([CatalogSeeder::class, LensSeeder::class, StockSeeder::class]);
    $frames = Product::count();

    $this->seed(ShowcaseSeeder::class);
    $counts = [Product::count(), Branch::count(), BranchStock::count(), User::count()];
    $this->seed(ShowcaseSeeder::class);
    expect([Product::count(), Branch::count(), BranchStock::count(), User::count()])->toBe($counts);

    $this->getJson('/api/v1/home')->assertJsonPath('data.kinds', ['contact', 'accessory'])->assertJsonPath('data.banner.title', ShowcaseSeeder::BANNER_TITLE);
    $this->getJson('/api/v1/products/demo-frame-sun')->assertJsonPath('data.in_stock', false);
    $this->getJson('/api/v1/products/demo-lens-toric')->assertJsonCount(8, 'data.variants');
    expect(User::chatStaff('doctor'))->toHaveCount(2)->and(User::chatStaff('technician'))->toHaveCount(2);

    $this->artisan('bana:wipe-demo --force')->assertSuccessful();

    expect(Product::count())->toBe($frames - count(CatalogSeeder::demoSlugs()))
        ->and(Branch::count())->toBe(0)
        ->and(LensAddon::whereIn('slug', ShowcaseSeeder::ADDON_SLUGS)->count())->toBe(0)
        ->and(User::whereIn('email', array_keys(ShowcaseSeeder::STAFF))->count())->toBe(0);
});

it('brings old demo prices down to sensible ones on staging only', function () {
    Storage::fake('public');
    $this->seed([CatalogSeeder::class, LensSeeder::class]);
    $variant = ProductVariant::where('sku', 'BN-001-BLK')->firstOrFail();
    $variant->update(['price' => 1850000, 'compare_at_price' => 2300000]);
    $edited = ProductVariant::where('sku', 'BN-001-HAV')->firstOrFail();
    $edited->update(['price' => 45000]);
    $migration = require database_path('migrations/2026_12_16_000006_fix_staging_demo_prices.php');

    $migration->up();
    expect($variant->refresh()->price)->toBe(1850000);

    config(['app.url' => 'https://bana-api-staging.example.test']);
    $migration->up();
    $migration->up();
    expect($variant->refresh()->only('price', 'compare_at_price'))->toBe(['price' => 18500, 'compare_at_price' => 23000])
        ->and($edited->refresh()->price)->toBe(45000);
});

it('files the samples under lens and accessory types, with something on sale in each section', function () {
    Storage::fake('public');
    $this->seed([CatalogSeeder::class, LensSeeder::class, ShowcaseSeeder::class]);

    foreach (['contact' => 'lens-cosmetic', 'accessory' => 'solutions'] as $kind => $category) {
        $this->getJson("/api/v1/products?kind={$kind}&category={$category}")->assertOk()->assertJsonCount(1, 'data');
        expect($this->getJson("/api/v1/products?kind={$kind}&on_sale=1")->json('data'))->not->toBeEmpty();
    }

    $this->getJson('/api/v1/products?kind=accessory&on_sale=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'demo-solution');
    $this->getJson('/api/v1/products?kind=accessory&on_sale=1')->assertJsonPath('data.0.discount_percent', 20)->assertJsonPath('data.0.compare_at_price', null);

    expect(collect($this->getJson('/api/v1/home')->json('data.categories'))->pluck('slug'))
        ->toContain('lens-medical-clear', 'lens-medical-color', 'lens-cosmetic', 'solutions', 'lens-cases');
});
