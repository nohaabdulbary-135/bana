<?php

use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists brands, categories and products', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create();

    Livewire::test(ListBrands::class)->assertOk()->assertCanSeeTableRecords([$product->brand]);
    Livewire::test(ListCategories::class)->assertOk();
    Livewire::test(ListProducts::class)->assertOk()->assertCanSeeTableRecords([$product]);
});

it('creates a product with a variant priced in whole units and stored in the smallest unit', function () {
    $undoRepeaterFake = Repeater::fake();
    $brand = Brand::factory()->create();
    $category = Category::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => 'Crystal Square',
            'slug' => 'crystal-square',
            'brand_id' => $brand->id,
            'categories' => [$category->id],
            'shape' => 'square',
            'variants' => [
                ['color_name' => 'شفاف', 'color_hex' => '#E5E7EB', 'sku' => 'LC-900', 'price' => 18500, 'compare_at_price' => 23000, 'is_active' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $product = Product::where('slug', 'crystal-square')->firstOrFail();
    expect($product->categories->pluck('id')->all())->toBe([$category->id])
        ->and($product->variants)->toHaveCount(1)
        ->and($product->variants->first()->price)->toBe(18500 * 10 ** config('bana.currency.decimals'))
        ->and($product->variants->first()->compare_at_price)->toBe(23000 * 10 ** config('bana.currency.decimals'));
});

it('rejects a price before discount that is not higher than the price', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => 'Cheap',
            'slug' => 'cheap',
            'brand_id' => Brand::factory()->create()->id,
            'variants' => [
                ['color_name' => 'أسود', 'color_hex' => '#111111', 'sku' => 'X-1', 'price' => 100, 'compare_at_price' => 90],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['variants.0.compare_at_price' => 'gt']);

    $undoRepeaterFake();

    expect(Product::where('slug', 'cheap')->exists())->toBeFalse();
});

it('shows stored prices in whole units when editing', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create(['price' => 1850000]);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertOk()
        ->assertSchemaStateSet(fn (array $state): bool => collect($state['variants'])->first()['price'] == 18500);
})->skip(fn (): bool => config('bana.currency.decimals') !== 2, 'Assumes 2 currency decimals');

it('only lets a brand without products be deleted', function () {
    $used = Product::factory()->create()->brand;
    $empty = Brand::factory()->create();

    Livewire::test(EditBrand::class, ['record' => $used->getRouteKey()])->assertActionHidden(DeleteAction::class);
    Livewire::test(EditBrand::class, ['record' => $empty->getRouteKey()])->assertActionVisible(DeleteAction::class);
});

it('saves a category icon from the app icon list and exposes it in the home api', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm(['name' => 'Sun', 'slug' => 'sun', 'icon' => 'sun', 'sort_order' => 0])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateCategory::class)
        ->fillForm(['name' => 'Bad', 'slug' => 'bad', 'icon' => 'rocket', 'sort_order' => 0])
        ->call('create')
        ->assertHasFormErrors(['icon']);

    // The home api only lists categories that have active products with an active variant.
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create();
    $product->categories()->attach(Category::where('slug', 'sun')->firstOrFail());

    $this->getJson('/api/v1/home')->assertJsonPath('data.categories.0.icon', 'sun');
});
