<?php

use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Currencies\Pages\CreateCurrency;
use App\Filament\Resources\Currencies\Pages\ListCurrencies;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The migrations seed SAR as the starting base currency; these tests start from an empty table.
beforeEach(fn () => Currency::query()->delete());

it('lists branches and currencies in the admin panel', function () {
    $this->actingAs(User::factory()->create());
    $branch = Branch::factory()->create();
    $currency = Currency::factory()->base()->create();

    Livewire::test(ListBranches::class)->assertOk()->assertCanSeeTableRecords([$branch]);
    Livewire::test(ListCurrencies::class)->assertOk()->assertCanSeeTableRecords([$currency]);
});

it('creates a branch from the admin panel', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(CreateBranch::class)
        ->fillForm(['name' => 'فرع الرياض', 'city' => 'الرياض', 'sort_order' => 1])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Branch::where('name', 'فرع الرياض')->first())
        ->city->toBe('الرياض')
        ->allows_pickup->toBeTrue()
        ->is_active->toBeTrue();
});

it('creates a currency and stores its code in uppercase', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(CreateCurrency::class)
        ->fillForm(['code' => 'sar', 'name' => 'ريال سعودي', 'decimals' => 2, 'exchange_rate' => 1, 'rounding' => 1, 'sort_order' => 0, 'is_base' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Currency::first())->code->toBe('SAR')->is_base->toBeTrue();
});

it('keeps exactly one base currency', function () {
    $old = Currency::factory()->base()->create();
    $new = Currency::factory()->create();

    $new->update(['is_base' => true]);

    expect($old->fresh()->is_base)->toBeFalse()
        ->and($new->fresh()->is_base)->toBeTrue()
        ->and(Currency::where('is_base', true)->count())->toBe(1);
});

it('falls back to the configured currency until a base is set', function () {
    expect(Currency::base())->toBe(config('bana.currency'));

    Currency::factory()->base()->create(['code' => 'SAR', 'decimals' => 2]);

    expect(Currency::base())->toBe(['code' => 'SAR', 'decimals' => 2]);
});

it('serves the base currency to the app', function () {
    Currency::factory()->base()->create(['code' => 'SAR', 'decimals' => 2]);

    $this->getJson('/api/v1/home')->assertOk()->assertJsonPath('data.currency', ['code' => 'SAR', 'decimals' => 2]);
    $this->getJson('/api/v1/lenses')->assertOk()->assertJsonPath('data.currency', ['code' => 'SAR', 'decimals' => 2]);
});

it('seeds Saudi riyal as the base currency only when none exists', function () {
    $migration = require database_path('migrations/2026_12_10_000006_seed_default_currency.php');

    $migration->up();
    expect(Currency::base())->toBe(['code' => 'SAR', 'decimals' => 2])
        ->and(Currency::where('code', 'SAR')->first())->is_base->toBeTrue();

    Currency::query()->delete();
    Currency::factory()->base()->create(['code' => 'USD']);
    $migration->up();
    expect(Currency::where('code', 'SAR')->exists())->toBeFalse()->and(Currency::base()['code'])->toBe('USD');
});
