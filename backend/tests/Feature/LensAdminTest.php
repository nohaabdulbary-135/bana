<?php

use App\Filament\Resources\LensAddons\Pages\CreateLensAddon;
use App\Filament\Resources\LensAddons\Pages\ListLensAddons;
use App\Filament\Resources\LensTypes\Pages\CreateLensType;
use App\Filament\Resources\LensTypes\Pages\EditLensType;
use App\Filament\Resources\LensTypes\Pages\ListLensTypes;
use App\Models\LensAddon;
use App\Models\LensPrice;
use App\Models\LensType;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lists lens types and addons', function () {
    $type = LensType::factory()->has(LensPrice::factory(), 'prices')->create();
    $addon = LensAddon::factory()->create();

    Livewire::test(ListLensTypes::class)->assertOk()->assertCanSeeTableRecords([$type]);
    Livewire::test(ListLensAddons::class)->assertOk()->assertCanSeeTableRecords([$addon]);
    Livewire::test(EditLensType::class, ['record' => $type->getRouteKey()])->assertOk();
});

it('creates a lens type with power price bands stored in the smallest unit', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateLensType::class)
        ->fillForm([
            'name' => 'نظر',
            'slug' => 'single',
            'icon' => 'single',
            'requires_prescription' => true,
            'sort_order' => 1,
            'prices' => [
                ['sph_min' => 0, 'sph_max' => 2, 'cyl_min' => 0, 'cyl_max' => 2, 'price' => 8000],
                ['sph_min' => 2.25, 'sph_max' => 4, 'cyl_min' => null, 'cyl_max' => null, 'price' => 12000],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $type = LensType::where('slug', 'single')->firstOrFail();
    $factor = 10 ** config('bana.currency.decimals');
    expect($type->prices)->toHaveCount(2)
        ->and($type->prices->pluck('price')->sort()->values()->all())->toBe([8000 * $factor, 12000 * $factor])
        ->and($type->priceFor(-3.0, -5.0))->toBe(12000 * $factor);
});

it('rejects an inverted power range and an unknown addon group', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateLensType::class)
        ->fillForm([
            'name' => 'Bad', 'slug' => 'bad', 'sort_order' => 0,
            'prices' => [['sph_min' => 4, 'sph_max' => 2, 'price' => 100]],
        ])
        ->call('create')
        ->assertHasFormErrors(['prices.0.sph_max']);

    $undoRepeaterFake();

    Livewire::test(CreateLensAddon::class)
        ->fillForm(['name' => 'X', 'slug' => 'x', 'group' => 'glitter', 'price' => 10, 'sort_order' => 0])
        ->call('create')
        ->assertHasFormErrors(['group']);

    Livewire::test(CreateLensAddon::class)
        ->fillForm(['name' => 'Photo', 'slug' => 'photo', 'group' => 'tint', 'price' => 15000, 'sort_order' => 0])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(LensAddon::where('slug', 'photo')->value('price'))->toBe(15000 * 10 ** config('bana.currency.decimals'));
});
