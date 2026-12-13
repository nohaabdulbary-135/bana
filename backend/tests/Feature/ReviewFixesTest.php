<?php

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\LensAddon;
use App\Models\LensType;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->customer = Customer::factory()->create();
    $this->branch = Branch::factory()->create();
    $this->variant = ProductVariant::factory()->create(['price' => 10000]);
    BranchStock::factory()->create(['product_variant_id' => $this->variant->id, 'branch_id' => $this->branch->id, 'quantity' => 2]);
    $this->actingAs($this->customer, 'customer');
});

function orderOf(Branch $branch, array ...$items): array
{
    return ['fulfillment' => 'pickup', 'branch_id' => $branch->id, 'payment_method' => 'pay_at_branch', 'items' => $items];
}

it('orders two pairs of glasses that share a lens add-on', function () {
    $type = LensType::factory()->create(['requires_prescription' => false]);
    $addon = LensAddon::factory()->create(['group' => 'coating']);
    $item = ['variant_id' => $this->variant->id, 'quantity' => 1, 'lens' => ['type_id' => $type->id, 'addon_ids' => [$addon->id]]];

    $this->postJson('/api/v1/orders', orderOf($this->branch, $item, $item))->assertCreated();
});

it('sells the frame alone without asking for a lens origin', function () {
    $type = LensType::factory()->create(['requires_prescription' => false, 'icon' => 'none']);
    LensAddon::factory()->create(['group' => 'origin']);

    $this->postJson('/api/v1/orders', orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 1, 'lens' => ['type_id' => $type->id, 'addon_ids' => []]]))
        ->assertCreated();
});

it('does not accept an empty prescription for a lens that needs one', function () {
    $type = LensType::factory()->create(['requires_prescription' => true]);

    $this->postJson('/api/v1/orders', orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 1, 'lens' => ['type_id' => $type->id, 'rx' => []]]))
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.lens.rx');
});

it('rejects a prescription with both eyes empty instead of failing', function () {
    $this->postJson('/api/v1/me/prescriptions', ['right' => '', 'left' => ''])->assertUnprocessable();
});

it('refuses a product whose brand was switched off', function () {
    $this->variant->product->brand->update(['is_active' => false]);

    $this->postJson('/api/v1/orders', orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 1]))->assertUnprocessable();
});

it('shows a color as sold out once open orders hold all of it', function () {
    $slug = $this->variant->product->slug;
    $this->getJson("/api/v1/products/{$slug}")->assertJsonPath('data.in_stock', true);

    $this->postJson('/api/v1/orders', orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 2]))->assertCreated();

    $this->getJson("/api/v1/products/{$slug}")->assertJsonPath('data.in_stock', false);
});

it('switches off an ordered color instead of deleting it', function () {
    $this->postJson('/api/v1/orders', orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 1]))->assertCreated();

    expect($this->variant->delete())->toBeFalse()
        ->and($this->variant->fresh()->is_active)->toBeFalse()
        ->and(Product::whereKey($this->variant->product_id)->exists())->toBeTrue();
});

it('keeps a branch that still has staff', function () {
    $branch = Branch::factory()->create();
    User::factory()->create(['branch_id' => $branch->id]);

    expect($branch->isInUse())->toBeTrue();
});
