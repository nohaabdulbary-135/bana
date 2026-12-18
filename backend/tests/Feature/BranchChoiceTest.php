<?php

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->variant = ProductVariant::factory()->create();
    [$this->full, $this->short] = [Branch::factory()->create(['sort_order' => 1]), Branch::factory()->create(['sort_order' => 0])];
    BranchStock::factory()->create(['branch_id' => $this->full->id, 'product_variant_id' => $this->variant->id, 'quantity' => 5]);
    BranchStock::factory()->create(['branch_id' => $this->short->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
});

it('says which branches cover the whole cart, without giving quantities', function () {
    $items = [['variant_id' => $this->variant->id, 'quantity' => 1], ['variant_id' => $this->variant->id, 'quantity' => 2]];

    $branches = collect($this->postJson('/api/v1/checkout/availability', ['items' => $items])->assertOk()->json('data'))->keyBy('id');

    expect($branches[$this->full->id]['missing'])->toBe([])
        ->and($branches[$this->short->id]['missing'])->toBe([$this->variant->id])
        ->and($branches[$this->full->id])->not->toHaveKey('quantity');
});

it('sends a delivery from the branch the customer chose, or refuses when it is short', function () {
    $address = $this->customer->addresses()->create(['label' => 'البيت', 'city' => 'الرياض', 'district' => 'العليا', 'street' => '1']);
    $order = fn (Branch $branch) => $this->postJson('/api/v1/orders', [
        'fulfillment' => 'delivery', 'address_id' => $address->id, 'branch_id' => $branch->id, 'payment_method' => 'cash_on_delivery',
        'items' => [['variant_id' => $this->variant->id, 'quantity' => 2]],
    ]);

    $order($this->short)->assertUnprocessable()->assertJsonValidationErrors('items');
    $order($this->full)->assertCreated();

    expect($this->customer->orders()->sole()->branch_id)->toBe($this->full->id);
});
