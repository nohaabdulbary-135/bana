<?php

use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Services\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->variant = ProductVariant::factory()->create(['price' => 10000, 'compare_at_price' => null]);
    $this->branch = Branch::factory()->create();
    BranchStock::factory()->create(['branch_id' => $this->branch->id, 'product_variant_id' => $this->variant->id, 'quantity' => 50]);
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    $this->items = [['variant_id' => $this->variant->id, 'quantity' => 2]];
    $this->check = fn (string $code) => $this->postJson('/api/v1/checkout/coupon', ['coupon' => $code, 'items' => $this->items]);
    $this->order = fn (?string $code) => $this->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => $this->branch->id, 'payment_method' => 'pay_at_branch', 'items' => $this->items, 'coupon' => $code,
    ]);
});

function coupon(array $attributes = []): Coupon
{
    return Coupon::create(['code' => 'eid20', 'type' => 'percent', 'value' => 20, ...$attributes]);
}

it('takes the discount off the order, with the cap, and matches any letter case', function () {
    coupon(['max_discount' => 3000]);

    ($this->check)(' Eid20 ')->assertOk()->assertJsonPath('data.discount', 3000)->assertJsonPath('data.subtotal', 20000);
    ($this->order)('eid20')->assertCreated()->assertJsonPath('data.total', 17000)->assertJsonPath('data.coupon_code', 'EID20');
});

it('counts a use until the order is cancelled', function () {
    coupon(['per_customer_limit' => 1]);
    $number = ($this->order)('EID20')->assertCreated()->json('data.number');

    ($this->order)('EID20')->assertUnprocessable()->assertJsonValidationErrors('coupon');
    $this->postJson("/api/v1/orders/{$number}/cancel")->assertOk();
    ($this->check)('EID20')->assertOk();
});

it('refuses a code that does not fit', function (array $attributes) {
    coupon($attributes);

    ($this->check)('EID20')->assertUnprocessable()->assertJsonValidationErrors('coupon');
    ($this->order)('EID20')->assertUnprocessable()->assertJsonValidationErrors('coupon');
    expect($this->customer->orders()->count())->toBe(0);
})->with([
    'switched off' => [['is_active' => false]],
    'ended' => [['ends_on' => '2020-01-01']],
    'not started' => [['starts_on' => '2099-01-01']],
    'under the minimum' => [['min_order' => 30000]],
    'another section' => [['kinds' => ['accessory']]],
    'another customer' => [['customer_ids' => [999999]]],
    'another brand' => [['brand_ids' => [999999]]],
]);

it('leaves out reduced products when told to', function () {
    $this->variant->update(['compare_at_price' => 15000]);
    coupon(['include_discounted' => false]);

    ($this->check)('EID20')->assertUnprocessable();
});

it('is for the first order only when told to, and a fixed amount never passes the cart', function () {
    coupon(['type' => 'fixed', 'value' => 999999, 'first_order_only' => true]);

    ($this->order)('EID20')->assertCreated()->assertJsonPath('data.total', 0);
    ($this->check)('EID20')->assertUnprocessable();
});

it('stops someone guessing codes', function () {
    coupon();
    foreach (range(1, 10) as $i) {
        ($this->check)("NOPE{$i}")->assertUnprocessable();
    }

    ($this->check)('EID20')->assertUnprocessable()->assertJsonPath('errors.coupon.0', 'محاولات كثيرة، حاول بعد قليل.');
});

it('is created from the dashboard with money typed in whole riyals', function () {
    $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'general_manager')->value('id')]), 'web');

    Livewire::test(CreateCoupon::class)
        ->fillForm(['code' => ' new50 ', 'type' => 'fixed', 'value' => 50, 'min_order' => 200])
        ->call('create')->assertHasNoFormErrors();

    expect(Coupon::sole())->code->toBe('NEW50')->value->toBe(5000)->min_order->toBe(20000);
});

it('shows in the sales report once the order is completed, net of the discount', function () {
    coupon();
    ($this->order)('EID20')->assertCreated();
    $this->customer->orders()->sole()->update(['status' => 'completed', 'completed_at' => now()]);

    $today = now(config('bana.timezone'))->toDateString();
    $sections = collect((new SalesReport($today, $today))->sections());

    expect($sections->firstWhere('title', 'الكوبونات')['rows'])->toBe([['EID20', 1, 4000, 16000]]);
});
