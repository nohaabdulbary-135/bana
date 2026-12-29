<?php

use App\Filament\Pages\GeneralSettings;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->branch = Branch::factory()->create();
    $this->variant = ProductVariant::factory()->create(['price' => 15000]);
    BranchStock::factory()->create(['product_variant_id' => $this->variant->id, 'branch_id' => $this->branch->id, 'quantity' => 10]);
    Setting::put(Setting::DELIVERY_FEE, 3000);
    Setting::put(Setting::DELIVERY_FREE_FROM, 20000);
    Setting::put(Setting::DELIVERY_CITIES, ['الرياض', 'جدة']);
    $this->actingAs($this->customer, 'customer');

    $this->order = function (array $extra = [], int $quantity = 1, string $city = 'الرياض') {
        $address = $this->customer->addresses()->create(['city' => $city, 'street' => 'شارع 1']);

        return $this->postJson('/api/v1/orders', [
            'fulfillment' => 'delivery', 'address_id' => $address->id, 'branch_id' => $this->branch->id, 'payment_method' => 'cash_on_delivery', 'delivery_fee' => 3000,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => $quantity]], ...$extra,
        ]);
    };
});

it('adds the fee to a small delivery and to everything counted from the total', function () {
    ($this->order)()->assertCreated()
        ->assertJsonPath('data.subtotal', 15000)
        ->assertJsonPath('data.delivery_fee', 3000)
        ->assertJsonPath('data.total', 18000)
        ->assertJsonPath('data.remaining_amount', 18000);
});

it('delivers free from the set amount, counted after the coupon', function () {
    ($this->order)(quantity: 2)->assertCreated()->assertJsonPath('data.delivery_fee', 0)->assertJsonPath('data.total', 30000);

    Coupon::create(['code' => 'HALF', 'type' => 'percent', 'value' => 50, 'is_active' => true]);
    ($this->order)(['coupon' => 'HALF'], 2)->assertCreated()->assertJsonPath('data.delivery_fee', 3000)->assertJsonPath('data.total', 18000);
});

it('charges exactly at the edge as free', function () {
    $this->variant->update(['price' => 20000]);
    ($this->order)()->assertCreated()->assertJsonPath('data.delivery_fee', 0);
});

it('never charges a pickup', function () {
    ($this->order)(['fulfillment' => 'pickup', 'payment_method' => 'pay_at_branch'])->assertCreated()->assertJsonPath('data.delivery_fee', 0)->assertJsonPath('data.total', 15000);
});

it('refuses an order whose fee the customer did not see', function () {
    ($this->order)(['delivery_fee' => null])->assertUnprocessable()->assertJsonValidationErrors('delivery_fee');
    ($this->order)(['delivery_fee' => 1000])->assertUnprocessable()->assertJsonValidationErrors('delivery_fee');

    expect(Order::count())->toBe(0);
});

it('delivers only to the listed cities, however they are spelled', function () {
    ($this->order)(city: 'الدمام')->assertUnprocessable()->assertJsonValidationErrors('address_id');
    ($this->order)(city: ' جده ')->assertCreated();

    expect(collect($this->getJson('/api/v1/me/addresses')->json('data'))->pluck('deliverable', 'city')->all())->toMatchArray(['الدمام' => false]);

    Setting::put(Setting::DELIVERY_CITIES, []);
    ($this->order)(city: 'الدمام')->assertCreated();
});

it('tells the app the delivery rules', function () {
    $this->getJson('/api/v1/checkout/options')->assertOk()
        ->assertJsonPath('data.delivery', ['fee' => 3000, 'free_from' => 20000, 'cities' => ['الرياض', 'جدة']]);
});

it('keeps the fee of an order when the setting changes later', function () {
    $number = ($this->order)()->json('data.number');
    Setting::put(Setting::DELIVERY_FEE, 9000);

    $this->getJson("/api/v1/orders/{$number}")->assertJsonPath('data.total', 18000);
});

it('is set from the dashboard in whole currency', function () {
    Currency::query()->delete();
    $factor = 10 ** Currency::base()['decimals'];

    Livewire::actingAs(User::factory()->create(), 'web')->test(GeneralSettings::class)
        ->fillForm(['delivery_fee' => 25, 'delivery_free_from' => null, 'delivery_cities' => ['الرياض']])
        ->call('save')->assertHasNoFormErrors();

    expect(Setting::deliveryFee())->toBe(25 * $factor)->and(Setting::deliveryFreeFrom())->toBeNull()->and(Setting::deliveryCities())->toBe(['الرياض']);
});
