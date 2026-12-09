<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything the customer app's home screen needs in one request.
 */
class HomeController extends Controller
{
    private const NEW_ARRIVALS_LIMIT = 20;

    public function __invoke(Request $request): JsonResponse
    {
        $activeProducts = fn (Builder $query) => $query->listable();

        $newArrivals = Product::query()
            ->listable()
            ->withCardRelations()
            ->latest()
            ->limit(self::NEW_ARRIVALS_LIMIT)
            ->get();

        return response()->json(['data' => [
            'currency' => Currency::base(),
            'brands' => BrandResource::collection(Brand::active()->orderBy('sort_order')->get())->resolve($request),
            // Only categories that currently have something to show.
            'categories' => CategoryResource::collection(
                Category::active()->whereHas('products', $activeProducts)->orderBy('sort_order')->get()
            )->resolve($request),
            'new_arrivals' => ProductResource::collection($newArrivals)->resolve($request),
        ]]);
    }
}
