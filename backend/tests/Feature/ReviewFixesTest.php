<?php

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\CatalogSheetImporter;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\LensAddon;
use App\Models\LensType;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountDeleter;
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
    $this->postJson('/api/v1/me/prescriptions', ['consent' => true, 'right' => '', 'left' => ''])->assertUnprocessable();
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

it('takes any quantity the stock covers', function () {
    BranchStock::query()->update(['quantity' => 60]);

    $this->postJson('/api/v1/orders', orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 50]))->assertCreated();
    $this->postJson('/api/v1/orders', orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 11]))->assertUnprocessable();
});

it('clears order notes when the account is deleted', function () {
    $this->postJson('/api/v1/orders', [...orderOf($this->branch, ['variant_id' => $this->variant->id, 'quantity' => 1]), 'notes' => 'اتصلوا بعد العصر'])->assertCreated();
    Order::query()->update(['status' => 'completed']);

    app(AccountDeleter::class)->delete($this->customer);

    expect(Order::first()->notes)->toBeNull();
});

it('leaves super admin accounts to super admins', function () {
    $super = User::factory()->create(['role_id' => Role::where('is_super', true)->value('id')]);
    $manager = User::factory()->create(['role_id' => Role::create(['key' => 'hr', 'name' => 'موارد', 'permissions' => ['users.manage'], 'is_super' => false])->id]);

    $this->actingAs($manager, 'web');
    expect(UserResource::canEdit($super))->toBeFalse()->and(UserResource::canDelete($super))->toBeFalse()->and(UserResource::canEdit($manager))->toBeTrue();

    $this->actingAs($super, 'web');
    expect(UserResource::canEdit($super))->toBeTrue();
});

it('refuses a price with a decimal comma instead of reading it as a hundred times more', function () {
    $amount = new ReflectionMethod(CatalogSheetImporter::class, 'amount');
    $read = fn (string $text): ?float => $amount->invoke(app(CatalogSheetImporter::class), $text);

    expect($read('12,50'))->toBeNull()
        ->and($read('1,250'))->toBe(1250.0)
        ->and($read('1,250.50'))->toBe(1250.5)
        ->and($read('99'))->toBe(99.0);
});
