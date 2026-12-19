<?php

use App\Filament\Resources\Discounts\Pages\CreateDiscount;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->variant = ProductVariant::factory()->create(['price' => 10000, 'compare_at_price' => null]);
    $this->product = $this->variant->product;
});

function discount(array $attributes = []): Discount
{
    return Discount::create(['name' => 'العيد', 'percent' => 20, ...$attributes]);
}

it('shows the reduced price, the old one and the sale badge without touching stored prices', function () {
    discount();

    $this->getJson('/api/v1/products?on_sale=1')->assertOk()
        ->assertJsonPath('data.0.price', 8000)->assertJsonPath('data.0.compare_at_price', 10000)
        ->assertJsonPath('data.0.discount_percent', 20)->assertJsonPath('data.0.variants.0.price', 8000);
    $this->getJson("/api/v1/products/{$this->product->slug}")->assertOk()->assertJsonPath('data.price', 8000);
    expect($this->variant->fresh())->price->toBe(10000)->compare_at_price->toBeNull();
});

it('does nothing outside its period, when off, or for another target', function (array $attributes) {
    discount($attributes);

    $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('data.0.price', 10000);
    $this->getJson('/api/v1/products?on_sale=1')->assertOk()->assertJsonCount(0, 'data');
})->with([
    'off' => [['is_active' => false]],
    'ended' => [['ends_on' => '2020-01-01']],
    'not started' => [['starts_on' => '2099-01-01']],
    'another section' => [['kinds' => ['accessory']]],
    'another brand' => [['brand_ids' => [999999]]],
    'another product' => [['product_ids' => [999999]]],
]);

it('takes the largest discount only, and leaves reduced products alone unless told', function () {
    discount();
    discount(['percent' => 50]);
    $this->getJson('/api/v1/products')->assertJsonPath('data.0.price', 5000);

    $this->variant->update(['price' => 9000, 'compare_at_price' => 10000]);
    $this->getJson('/api/v1/products')->assertJsonPath('data.0.price', 9000);

    Discount::query()->update(['include_discounted' => true]);
    $this->getJson('/api/v1/products')->assertJsonPath('data.0.price', 4500)->assertJsonPath('data.0.compare_at_price', 10000);
});

it('sorts by the price after discount', function () {
    $cheaper = ProductVariant::factory()->create(['price' => 9000, 'compare_at_price' => null]);
    discount(['product_ids' => [$this->product->id]]);

    $this->getJson('/api/v1/products?sort=price_asc')->assertOk()
        ->assertJsonPath('data.0.id', $this->product->id)->assertJsonPath('data.1.id', $cheaper->product_id);
});

it('charges the reduced price on the quote and on the order', function () {
    $branch = Branch::factory()->create();
    BranchStock::factory()->create(['branch_id' => $branch->id, 'product_variant_id' => $this->variant->id, 'quantity' => 50]);
    $this->actingAs(Customer::factory()->create(), 'customer');
    discount();
    $items = [['variant_id' => $this->variant->id, 'quantity' => 2]];

    $this->postJson('/api/v1/checkout/coupon', ['items' => $items])->assertOk()
        ->assertJsonPath('data.subtotal', 16000)->assertJsonPath('data.lines.0.frame_price', 8000);
    $this->postJson('/api/v1/orders', ['fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch', 'items' => $items])
        ->assertCreated()->assertJsonPath('data.total', 16000);
});

it('is created from the dashboard', function () {
    $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'general_manager')->value('id')]), 'web');

    Livewire::test(CreateDiscount::class)->fillForm(['name' => 'شتاء', 'percent' => 15])->call('create')->assertHasNoFormErrors();

    expect(Discount::sole())->percent->toBe(15)->include_discounted->toBeFalse();
});
