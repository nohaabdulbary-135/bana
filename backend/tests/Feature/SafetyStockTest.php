<?php

use App\Filament\Pages\GeneralSettings;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    $this->branch = Branch::factory()->create();
    $this->variant = ProductVariant::factory()->create();
    BranchStock::factory()->create(['product_variant_id' => $this->variant->id, 'branch_id' => $this->branch->id, 'quantity' => 3]);
});

function orderQuantity(int $quantity): TestResponse
{
    return test()->actingAs(Customer::factory()->create(), 'customer')->postJson('/api/v1/orders', [
        'fulfillment' => 'pickup', 'branch_id' => test()->branch->id, 'payment_method' => 'pay_at_branch',
        'items' => [['variant_id' => test()->variant->id, 'quantity' => $quantity]],
    ]);
}

it('defaults to no safety stock', function () {
    expect(Setting::safetyStock())->toBe(0);
    orderQuantity(3)->assertCreated();
});

it('never sells the units kept back', function () {
    Setting::put(Setting::SAFETY_STOCK, 1);

    orderQuantity(3)->assertUnprocessable();
    orderQuantity(2)->assertCreated();
    // 3 in stock − 2 held − 1 kept back = nothing left to sell.
    orderQuantity(1)->assertUnprocessable();
});

it('shows a color as out of stock in the app when only the kept-back units remain', function () {
    $slug = $this->variant->product->slug;
    $this->getJson("/api/v1/products/{$slug}")->assertJsonPath('data.variants.0.in_stock', true);

    Setting::put(Setting::SAFETY_STOCK, 3);
    $this->getJson("/api/v1/products/{$slug}")->assertJsonPath('data.variants.0.in_stock', false);
});

it('is edited by settings staff only', function () {
    Livewire::actingAs(User::factory()->create(), 'web')->test(GeneralSettings::class)
        ->assertSet('data.safety_stock', 0)
        ->set('data.safety_stock', 2)->call('save')->assertHasNoFormErrors();
    expect(Setting::safetyStock())->toBe(2);

    Livewire::actingAs(User::factory()->create(), 'web')->test(GeneralSettings::class)
        ->set('data.safety_stock', -1)->call('save')->assertHasFormErrors(['safety_stock']);

    $this->actingAs(User::factory()->withRole('branch_staff')->create(), 'web')->get('/admin/general-settings')->assertForbidden();
    $this->actingAs(User::factory()->create(), 'web')->get('/admin/general-settings')->assertOk()->assertSee('حد الأمان');
});
