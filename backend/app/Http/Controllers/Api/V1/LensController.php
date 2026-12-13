<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LensQuoteRequest;
use App\Models\Currency;
use App\Models\LensAddon;
use App\Models\LensPrice;
use App\Models\LensType;
use Illuminate\Http\JsonResponse;

/**
 * Lens options and server-side lens pricing. Prescriptions passed here are never logged or stored.
 */
class LensController extends Controller
{
    public function index(): JsonResponse
    {
        $types = LensType::active()->with('prices')->orderBy('sort_order')->get();
        $addons = LensAddon::active()->with('typePrices')->orderBy('sort_order')->get();

        return response()->json(['data' => [
            'currency' => Currency::base(),
            'types' => $types->map(fn (LensType $type): array => [
                'id' => $type->id,
                'name' => $type->name,
                'slug' => $type->slug,
                'description' => $type->description,
                'requires_prescription' => $type->requires_prescription,
                'icon' => $type->icon,
                'price_from' => $type->priceFrom(),
                'prices' => $type->prices->sortBy('price')->values()->map(fn (LensPrice $price): array => [
                    'sph_min' => self::power($price->sph_min),
                    'sph_max' => self::power($price->sph_max),
                    'cyl_min' => self::power($price->cyl_min),
                    'cyl_max' => self::power($price->cyl_max),
                    'price' => $price->price,
                ]),
            ]),
            'addons' => $addons->map(fn (LensAddon $addon): array => [
                'id' => $addon->id,
                'name' => $addon->name,
                'slug' => $addon->slug,
                'description' => $addon->description,
                'group' => $addon->group,
                'price' => $addon->price,
                // By lens type id; a type not listed costs `price`.
                'type_prices' => (object) $addon->pricesByType(),
            ]),
            'groups' => collect(LensAddon::GROUPS)->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
                'multiple' => in_array($key, LensAddon::MULTIPLE_GROUPS, true),
                'required' => in_array($key, LensAddon::REQUIRED_GROUPS, true),
            ])->values(),
        ]]);
    }

    public function quote(LensQuoteRequest $request): JsonResponse
    {
        $type = LensType::with('prices')->findOrFail($request->validated('lens_type_id'));
        $prescription = $request->validated('prescription');

        $lensPrice = $type->requires_prescription && $prescription === null
            ? null
            : $type->priceForPrescription($prescription);
        $addonsPrice = (int) LensAddon::with('typePrices')->whereIn('id', $request->validated('addon_ids') ?? [])->get()
            ->sum(fn (LensAddon $addon): int => $addon->priceFor($type->id));

        return response()->json(['data' => [
            'lens_price' => $lensPrice,
            'addons_price' => $addonsPrice,
            'total' => $lensPrice === null ? null : $lensPrice + $addonsPrice,
            'price_from' => $type->priceFrom(),
        ]]);
    }

    private static function power(?string $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
