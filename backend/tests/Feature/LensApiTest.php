<?php

use App\Models\LensAddon;
use App\Models\LensPrice;
use App\Models\LensType;
use Database\Seeders\LensSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Single vision bands as seeded: |SPH| 0–2 → 8,000; 2.25–4 → 12,000; 4.25–6 or |CYL| > 2 → 18,000 (YER × 100).
 */
function singleVision(): LensType
{
    $type = LensType::factory()->create();
    foreach ([[0, 2, 0, 2, 800000], [2.25, 4, 0, 2, 1200000], [4.25, 6, 0, 2, 1800000], [0, 6, 2.25, 4, 1800000]] as [$sphMin, $sphMax, $cylMin, $cylMax, $price]) {
        LensPrice::factory()->for($type)->create(['sph_min' => $sphMin, 'sph_max' => $sphMax, 'cyl_min' => $cylMin, 'cyl_max' => $cylMax, 'price' => $price]);
    }

    return $type->load('prices');
}

/**
 * @return array{right: array{sph: float, cyl: float}, left: array{sph: float, cyl: float}}
 */
function rx(float $rightSph, float $rightCyl, float $leftSph = 0, float $leftCyl = 0): array
{
    return ['right' => ['sph' => $rightSph, 'cyl' => $rightCyl], 'left' => ['sph' => $leftSph, 'cyl' => $leftCyl]];
}

it('matches price bands on absolute power with inclusive bounds', function () {
    $type = singleVision();

    expect($type->priceFor(-2.0, 0))->toBe(800000)
        ->and($type->priceFor(2.25, -0.5))->toBe(1200000)
        ->and($type->priceFor(-4.0, -2.0))->toBe(1200000)
        ->and($type->priceFor(4.25, 0))->toBe(1800000)
        ->and($type->priceFor(1.0, -2.25))->toBe(1800000)
        ->and($type->priceFor(-7.0, 0))->toBeNull()
        ->and($type->priceFor(null, null))->toBe(800000)
        ->and($type->priceFrom())->toBe(800000);
});

it('treats null bounds as open and uses the worse eye for a prescription', function () {
    $open = LensType::factory()->withoutPrescription()->create();
    LensPrice::factory()->for($open)->create(['price' => 600000]);
    $atLeast = LensType::factory()->create();
    LensPrice::factory()->for($atLeast)->create(['sph_min' => 3, 'price' => 900000]);

    expect($open->priceFor(-19.75, 9.5))->toBe(600000)
        ->and($atLeast->priceFor(3.0, 0))->toBe(900000)
        ->and($atLeast->priceFor(2.75, 0))->toBeNull()
        ->and(LensType::worseEye(rx(-1.0, -2.5, 3.5, -0.5)))->toBe([3.5, 2.5])
        ->and(singleVision()->priceForPrescription(rx(-1.0, -0.5, 3.0, 0)))->toBe(1200000);
});

it('lists active lens types with price bands, addons and groups', function () {
    $type = singleVision();
    LensType::factory()->inactive()->create();
    $addon = LensAddon::factory()->create(['group' => 'tint', 'price' => 800000]);
    LensAddon::factory()->inactive()->create();

    $this->getJson('/api/v1/lenses')
        ->assertOk()
        ->assertJsonPath('data.currency.code', config('bana.currency.code'))
        ->assertJsonCount(1, 'data.types')
        ->assertJsonPath('data.types.0.id', $type->id)
        ->assertJsonPath('data.types.0.requires_prescription', true)
        ->assertJsonPath('data.types.0.price_from', 800000)
        ->assertJsonPath('data.types.0.prices.0', ['sph_min' => 0, 'sph_max' => 2, 'cyl_min' => 0, 'cyl_max' => 2, 'price' => 800000])
        ->assertJsonPath('data.types.0.prices.1.sph_min', 2.25)
        ->assertJsonCount(1, 'data.addons')
        ->assertJsonPath('data.addons.0', ['id' => $addon->id, 'name' => $addon->name, 'slug' => $addon->slug, 'description' => $addon->description, 'group' => 'tint', 'price' => 800000, 'type_prices' => []])
        ->assertJsonPath('data.groups', [
            ['key' => 'origin', 'label' => LensAddon::GROUPS['origin'], 'multiple' => false, 'required' => true],
            ['key' => 'coating', 'label' => LensAddon::GROUPS['coating'], 'multiple' => true, 'required' => false],
            ['key' => 'thickness', 'label' => LensAddon::GROUPS['thickness'], 'multiple' => false, 'required' => false],
            ['key' => 'tint', 'label' => LensAddon::GROUPS['tint'], 'multiple' => false, 'required' => false],
        ]);
});

it('quotes the lens price from the worse eye plus addons', function () {
    $type = singleVision();
    $coatings = LensAddon::factory()->count(2)->create(['group' => 'coating', 'price' => 400000]);
    $thin = LensAddon::factory()->create(['group' => 'thickness', 'price' => 600000]);

    $this->postJson('/api/v1/lenses/quote', [
        'lens_type_id' => $type->id,
        'addon_ids' => [...$coatings->modelKeys(), $thin->id],
        'prescription' => rx(-1.5, -0.25, -4.5, -1.0),
    ])
        ->assertOk()
        ->assertExactJson(['data' => ['lens_price' => 1800000, 'addons_price' => 1400000, 'total' => 3200000, 'price_from' => 800000]]);
});

it('returns a null lens price with the from price when the prescription is missing or out of range', function () {
    $type = singleVision();

    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id])
        ->assertOk()
        ->assertExactJson(['data' => ['lens_price' => null, 'addons_price' => 0, 'total' => null, 'price_from' => 800000]]);

    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'prescription' => rx(-8.0, 0)])
        ->assertOk()
        ->assertJsonPath('data.lens_price', null);
});

it('prices a non-prescription type without a prescription', function () {
    $type = LensType::factory()->withoutPrescription()->create();
    LensPrice::factory()->for($type)->create(['price' => 600000]);

    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'addon_ids' => []])
        ->assertOk()
        ->assertJsonPath('data.lens_price', 600000)
        ->assertJsonPath('data.total', 600000);
});

it('rejects two addons from a pick-one group, inactive ids and invalid powers', function () {
    $type = singleVision();
    $tints = LensAddon::factory()->count(2)->create(['group' => 'tint']);
    $inactiveAddon = LensAddon::factory()->inactive()->create();
    $inactiveType = LensType::factory()->inactive()->create();

    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'addon_ids' => $tints->modelKeys()])
        ->assertUnprocessable()->assertJsonValidationErrors('addon_ids');
    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'addon_ids' => [$inactiveAddon->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('addon_ids.0');
    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $inactiveType->id])
        ->assertUnprocessable()->assertJsonValidationErrors('lens_type_id');
    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'prescription' => rx(-1.3, 0)])
        ->assertUnprocessable()->assertJsonValidationErrors('prescription.right.sph');
    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'prescription' => rx(-1.0, -10.25)])
        ->assertUnprocessable()->assertJsonValidationErrors('prescription.right.cyl');
    $this->postJson('/api/v1/lenses/quote', ['lens_type_id' => $type->id, 'prescription' => ['right' => ['sph' => -1]]])
        ->assertUnprocessable()->assertJsonValidationErrors('prescription.left');
});

it('seeds the demo lens settings idempotently', function () {
    $this->seed(LensSeeder::class);
    $this->seed(LensSeeder::class);

    expect(LensType::count())->toBe(5)
        ->and(LensAddon::count())->toBe(9)
        ->and(LensType::where('slug', 'single-vision')->firstOrFail()->prices()->count())->toBe(4);

    $this->getJson('/api/v1/lenses')->assertOk()->assertJsonCount(5, 'data.types')->assertJsonCount(9, 'data.addons');
});
