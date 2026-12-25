<?php

use App\Filament\Widgets\NeedsAttention;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('creates a general manager that can open the panel', function () {
    $this->artisan('bana:create-admin', ['--name' => 'مدير', '--email' => 'owner@example.com'])
        ->expectsQuestion('كلمة المرور (8 أحرف على الأقل)', 'a-long-secret')
        ->expectsOutputToContain('owner@example.com')
        ->assertSuccessful();

    $user = User::where('email', 'owner@example.com')->first();

    expect($user->role->key)->toBe('general_manager')
        ->and($user->canAccessPanel(Filament\Facades\Filament::getPanel('admin')))->toBeTrue()
        ->and($user->hasPermission('users.manage'))->toBeTrue();
});

it('can create an account with another role and refuses bad input', function () {
    $this->artisan('bana:create-admin', ['--name' => 'محتوى', '--email' => 'content@example.com', '--role' => 'content_manager'])
        ->expectsQuestion('كلمة المرور (8 أحرف على الأقل)', 'a-long-secret')
        ->assertSuccessful();

    expect(User::where('email', 'content@example.com')->first()->role->key)->toBe('content_manager');

    $this->artisan('bana:create-admin', ['--name' => 'x', '--email' => 'content@example.com'])
        ->expectsQuestion('كلمة المرور (8 أحرف على الأقل)', 'a-long-secret')
        ->assertFailed();

    $this->artisan('bana:create-admin', ['--name' => 'x', '--email' => 'new@example.com', '--role' => 'nope'])->assertFailed();
    expect(User::where('email', 'new@example.com')->exists())->toBeFalse();
});

it('counts colors that no active branch holds', function () {
    $this->actingAs(User::factory()->create());
    $product = Product::factory()->create();
    $held = ProductVariant::factory()->for($product)->create();
    ProductVariant::factory()->for($product)->create();
    // Not on sale: a hidden product's color is nothing to act on.
    ProductVariant::factory()->for(Product::factory()->create(['is_active' => false]))->create();
    BranchStock::factory()->for($held, 'variant')->for(Branch::factory())->create(['quantity' => 3]);

    expect(ProductVariant::soldOut()->count())->toBe(1);
    Livewire::test(NeedsAttention::class)->assertSee('ألوان نفدت من كل الفروع');

    $this->get('/admin')->assertOk()->assertDontSee('github.com/filamentphp');
});
