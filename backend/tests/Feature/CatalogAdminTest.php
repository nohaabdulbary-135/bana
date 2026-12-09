<?php

use App\Filament\Resources\Banners\Pages\CreateBanner;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

it('hides deleting products and branches that orders still point to', function () {
    $branch = Branch::factory()->create();
    $ordered = Product::factory()->create();
    $variant = ProductVariant::factory()->for($ordered)->create();
    $free = Product::factory()->create();
    ProductVariant::factory()->for($free)->create();
    $order = Order::create([
        'number' => 'BN-000001', 'customer_id' => Customer::factory()->create()->id, 'status' => 'pending', 'fulfillment' => 'pickup',
        'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch', 'deposit_percent' => 0, 'currency_code' => 'SAR', 'currency_decimals' => 2,
        'subtotal' => 100, 'deposit_amount' => 0,
    ]);
    $order->items()->create(['product_variant_id' => $variant->id, 'product_name' => 'x', 'sku' => $variant->sku, 'color_name' => 'أسود', 'quantity' => 1, 'frame_price' => 100, 'rx_mode' => 'none']);

    Livewire::test(EditProduct::class, ['record' => $ordered->getRouteKey()])->assertActionHidden(DeleteAction::class);
    Livewire::test(EditProduct::class, ['record' => $free->getRouteKey()])->assertActionVisible(DeleteAction::class);

    Livewire::test(ListProducts::class)->callTableBulkAction(DeleteBulkAction::class, [$ordered, $free]);
    expect(Product::whereKey($ordered->id)->exists())->toBeTrue()
        ->and(Product::whereKey($free->id)->exists())->toBeFalse();

    $unused = Branch::factory()->create();
    Livewire::test(ListBranches::class)
        ->assertTableActionHidden(DeleteAction::class, $branch)
        ->assertTableActionVisible(DeleteAction::class, $unused);
    Livewire::test(EditBranch::class, ['record' => $branch->getRouteKey()])->assertActionHidden(DeleteAction::class);
});

it('refuses SVG images for banners', function () {
    Storage::fake('public');

    Livewire::test(CreateBanner::class)
        ->fillForm(['title' => 'عرض', 'target_type' => 'sale', 'sort_order' => 0, 'image_path' => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml')])
        ->call('create')
        ->assertHasFormErrors(['image_path']);

    Livewire::test(CreateBanner::class)
        ->fillForm(['title' => 'عرض', 'target_type' => 'sale', 'sort_order' => 0, 'image_path' => UploadedFile::fake()->image('offer.png')])
        ->call('create')
        ->assertHasNoFormErrors();
});
