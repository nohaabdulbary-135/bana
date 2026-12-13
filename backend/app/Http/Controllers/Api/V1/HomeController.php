<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\PublicFileUrl;
use App\Models\Banner;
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
        $activeProducts = fn (Builder $query) => $query->listable()->where('kind', 'frame');

        $newArrivals = Product::query()
            ->listable()
            ->withCardRelations()
            ->where('kind', 'frame')
            ->latest()
            ->limit(self::NEW_ARRIVALS_LIMIT)
            ->get();

        return response()->json(['data' => [
            'currency' => Currency::base(),
            'banner' => $this->banner(),
            'brands' => BrandResource::collection(Brand::active()->orderBy('sort_order')->get())->resolve($request),
            // Only categories that currently have something to show.
            'categories' => CategoryResource::collection(
                Category::active()
                    ->where(fn (Builder $query) => $query
                        ->whereHas('products', $activeProducts)
                        // Lens and accessory types live on their own shelves.
                        ->orWhere(fn (Builder $shelf) => $shelf
                            ->whereIn('kind', ['contact', 'accessory'])
                            ->whereHas('products', fn (Builder $products) => $products->listable())))
                    ->orderBy('sort_order')
                    ->get()
            )->resolve($request),
            // Other shelves the app may offer (contact lenses, accessories): only those with something to sell.
            'kinds' => Product::query()->listable()->where('kind', '!=', 'frame')->distinct()->orderByDesc('kind')->pluck('kind'),
            'new_arrivals' => ProductResource::collection($newArrivals)->resolve($request),
        ]]);
    }

    /**
     * The live offer, or null so the app shows its general text about bana.
     *
     * @return array<string, mixed>|null
     */
    private function banner(): ?array
    {
        $banner = Banner::live()->first();

        return $banner === null ? null : [
            'eyebrow' => $banner->eyebrow,
            'title' => $banner->title,
            'button_label' => $banner->button_label,
            'image_url' => PublicFileUrl::for($banner->image_path),
            'target' => $banner->target_type === 'none' ? null : ['type' => $banner->target_type, 'value' => $banner->target_value],
        ];
    }
}
