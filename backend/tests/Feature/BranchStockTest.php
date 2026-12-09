<?php

use App\Filament\Resources\BranchStocks\Pages\CreateBranchStock;
use App\Filament\Resources\BranchStocks\Pages\ListBranchStocks;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('lists stock rows and adds a quantity for a variant in a branch', function () {
    $this->actingAs(User::factory()->create());
    $stock = BranchStock::factory()->create();
    $variant = ProductVariant::factory()->create();
    $branch = Branch::factory()->create();

    Livewire::test(ListBranchStocks::class)->assertOk()->assertCanSeeTableRecords([$stock]);

    Livewire::test(CreateBranchStock::class)
        ->fillForm(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 7])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(BranchStock::where('product_variant_id', $variant->id)->where('branch_id', $branch->id)->value('quantity'))->toBe(7);
});

it('refuses a second row for the same variant and branch', function () {
    $this->actingAs(User::factory()->create());
    $stock = BranchStock::factory()->create();

    Livewire::test(CreateBranchStock::class)
        ->fillForm(['product_variant_id' => $stock->product_variant_id, 'branch_id' => $stock->branch_id, 'quantity' => 3])
        ->call('create')
        ->assertHasFormErrors(['branch_id' => 'unique']);
});

it('keeps a branch that still holds stock', function () {
    $stock = BranchStock::factory()->create();

    expect(fn () => $stock->branch->delete())->toThrow(QueryException::class);
});

it('flags variants as in stock only when an active branch holds units', function () {
    $product = Product::factory()->create();
    $held = ProductVariant::factory()->for($product)->create();
    $empty = ProductVariant::factory()->for($product)->create();
    $closed = ProductVariant::factory()->for($product)->create();
    BranchStock::factory()->for($held, 'variant')->create(['quantity' => 4]);
    BranchStock::factory()->for($empty, 'variant')->create(['quantity' => 0]);
    BranchStock::factory()->for($closed, 'variant')->for(Branch::factory()->state(['is_active' => false]))->create(['quantity' => 9]);

    $variants = collect($this->getJson("/api/v1/products/{$product->slug}")->assertOk()->json('data.variants'))->keyBy('id');

    expect($variants[$held->id]['in_stock'])->toBeTrue()
        ->and($variants[$empty->id]['in_stock'])->toBeFalse()
        ->and($variants[$closed->id]['in_stock'])->toBeFalse();
});
