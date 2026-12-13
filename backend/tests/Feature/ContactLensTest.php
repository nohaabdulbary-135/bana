<?php

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\LensType;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->branch = Branch::factory()->create();
});

/** A stocked variant of a product of the given kind. */
function stocked(Product $product, array $attributes = []): ProductVariant
{
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, ...$attributes]);
    BranchStock::factory()->create(['product_variant_id' => $variant->id, 'branch_id' => test()->branch->id, 'quantity' => 9]);

    return $variant;
}

function buy(array $item)
{
    return test()->actingAs(test()->customer, 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => test()->branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['quantity' => 1, ...$item]],
    ]);
}

it('keeps each shelf separate and tells the app which ones exist', function () {
    $frame = Product::factory()->create();
    $contact = Product::factory()->create(['kind' => 'contact']);
    stocked($frame);
    stocked($contact, ['color_name' => 'شفافة', 'sph' => -1]);
    stocked($contact, ['color_name' => 'شفافة', 'sph' => -2]);

    $this->getJson('/api/v1/products')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $frame->slug);
    // A card lists one variant per color; the product page lists every power.
    $this->getJson('/api/v1/products?kind=contact')->assertJsonCount(1, 'data')->assertJsonCount(1, 'data.0.variants');
    $this->getJson("/api/v1/products/{$contact->slug}")->assertJsonCount(2, 'data.variants')->assertJsonPath('data.variants.1.sph', -2);
    $this->getJson('/api/v1/home')->assertJsonPath('data.kinds', ['contact'])->assertJsonCount(1, 'data.new_arrivals');
});

it('sells a corrective contact lens only with the customer\'s own valid prescription', function () {
    $variant = stocked(Product::factory()->create(['kind' => 'contact']), ['color_name' => 'شفافة', 'sph' => -2.25]);

    buy(['variant_id' => $variant->id, 'eye' => 'right'])->assertJsonValidationErrorFor('items.0.prescription_id');

    $values = ['right' => ['sph' => -2.25], 'left' => ['sph' => -2]];
    $other = Customer::factory()->create()->prescriptions()->create(['values' => $values]);
    buy(['variant_id' => $variant->id, 'prescription_id' => $other->id])->assertJsonValidationErrorFor('items.0.prescription_id');

    $mine = $this->customer->prescriptions()->create(['values' => $values]);
    buy(['variant_id' => $variant->id, 'eye' => 'right', 'prescription_id' => $mine->id])
        ->assertCreated()->assertJsonPath('data.items.0.color_name', 'شفافة · العين اليمنى · SPH -2.25');
    expect(OrderItem::sole()->prescription_id)->toBe($mine->id);
});

it('sells a plain colored lens without a prescription, and never fits eyeglass lenses to it', function () {
    $variant = stocked(Product::factory()->create(['kind' => 'contact']), ['color_name' => 'عسلي', 'sph' => 0]);
    $lens = LensType::factory()->create(['requires_prescription' => false]);

    buy(['variant_id' => $variant->id, 'lens' => ['type_id' => $lens->id]])->assertJsonValidationErrorFor('items.0.lens');
    buy(['variant_id' => $variant->id])->assertCreated();
});

it('creates a contact lens with its powers from the dashboard', function () {
    $brand = Brand::factory()->create();

    Livewire::actingAs(User::factory()->create(), 'web')->test(CreateProduct::class)
        ->fillForm([
            'kind' => 'contact', 'name' => 'عدسة يومية', 'slug' => 'daily', 'brand_id' => $brand->id,
            'wear_period' => 'daily', 'lens_design' => 'sphere', 'pack_size' => 30,
            'variants' => [['color_name' => 'شفافة', 'color_hex' => '#FFFFFF', 'sku' => 'CL-200', 'sph' => -2, 'price' => 100]],
        ])
        ->call('create')->assertHasNoFormErrors();

    $product = Product::where('slug', 'daily')->firstOrFail();
    expect($product->kind)->toBe('contact')->and($product->variants->sole()->sph)->toBe(-2.0);
});

it('offers only the lenses in stock, and shows them again once restocked', function () {
    $contact = Product::factory()->create(['kind' => 'contact']);
    stocked($contact, ['color_name' => 'عسلي', 'sph' => -1, 'price' => 900]);
    $soldOut = ProductVariant::factory()->create(['product_id' => $contact->id, 'color_name' => 'رمادي', 'sph' => -2, 'price' => 100]);

    // The sold-out color and power are not offered, and do not set the price.
    $this->getJson("/api/v1/products/{$contact->slug}")->assertJsonCount(1, 'data.variants')->assertJsonPath('data.price', 900);
    $this->getJson('/api/v1/products?kind=contact')->assertJsonCount(1, 'data.0.variants');

    BranchStock::query()->update(['quantity' => 0]);
    $this->getJson('/api/v1/products?kind=contact')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/products/{$contact->slug}")->assertNotFound();
    $this->getJson('/api/v1/home')->assertJsonPath('data.kinds', []);

    BranchStock::factory()->create(['product_variant_id' => $soldOut->id, 'branch_id' => $this->branch->id, 'quantity' => 3]);
    $this->getJson("/api/v1/products/{$contact->slug}")->assertJsonCount(1, 'data.variants')->assertJsonPath('data.variants.0.color_name', 'رمادي');
});
