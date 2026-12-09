<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        $activeProducts = fn (Builder $query) => $query->active()->whereHas('variants', fn (Builder $variant) => $variant->where('is_active', true));

        $newArrivals = Product::query()
            ->tap($activeProducts)
            ->where('is_new', true)
            ->with([
                'brand',
                'categories' => fn ($query) => $query->active(),
                'variants' => fn (HasMany $query) => $query->where('is_active', true),
            ])
            ->latest()
            ->limit(self::NEW_ARRIVALS_LIMIT)
            ->get();

        return response()->json(['data' => [
            'currency' => config('bana.currency'),
            'brands' => BrandResource::collection(Brand::active()->orderBy('sort_order')->get())->resolve($request),
            // Only categories that currently have something to show.
            'categories' => CategoryResource::collection(
                Category::active()->whereHas('products', $activeProducts)->orderBy('sort_order')->get()
            )->resolve($request),
            'new_arrivals' => ProductResource::collection($newArrivals)->resolve($request),
        ]]);
    }
}
