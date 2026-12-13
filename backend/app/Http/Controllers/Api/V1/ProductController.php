<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductIndexRequest;
use App\Http\Resources\ProductDetailResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Customer-facing catalog: filtered product listing and the product page.
 */
class ProductController extends Controller
{
    private const PER_PAGE = 20;

    private const RELATED_LIMIT = 6;

    public function index(ProductIndexRequest $request): AnonymousResourceCollection
    {
        $query = Product::query()
            ->listable()
            ->withCardRelations()
            ->where('kind', $request->validated('kind') ?? 'frame')
            ->when($request->validated('category'), fn (Builder $query, string $slug) => $query->whereHas(
                'categories',
                fn (Builder $category) => $category->active()->where('slug', $slug),
            ))
            ->when($request->validated('type'), fn (Builder $query, string $slug) => $query->whereHas(
                'categories',
                fn (Builder $category) => $category->active()->where('slug', $slug),
            ))
            ->when($request->validated('brand'), fn (Builder $query, string $slug) => $query->whereHas(
                'brand',
                fn (Builder $brand) => $brand->where('slug', $slug),
            ))
            // Only frames with a real reduction on at least one active color.
            ->when($request->boolean('on_sale'), fn (Builder $query) => $query->whereHas(
                'variants',
                fn (Builder $variant) => $variant->where('is_active', true)->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price'),
            ))
            ->when($request->validated('shape'), fn (Builder $query, string $shape) => $query->where('shape', $shape))
            // The app's search box promises frames or brands, so match either name.
            ->when($request->validated('q'), fn (Builder $query, string $search) => $query->where(
                fn (Builder $match) => $match->where('name', 'like', '%'.$search.'%')
                    ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', '%'.$search.'%'))
            ));

        match ($request->validated('sort') ?? 'new') {
            'price_asc', 'price_desc' => $query
                ->withMin(['variants as min_price' => fn (Builder $variant) => $variant->where('is_active', true)
                    ->when(($request->validated('kind') ?? 'frame') !== 'frame', fn (Builder $query) => $query->whereHas('stocks', Product::sellableStock()))], 'price')
                ->orderBy('min_price', $request->validated('sort') === 'price_asc' ? 'asc' : 'desc'),
            default => $query->latest(),
        };

        $products = $query
            ->orderByDesc('id')
            ->paginate((int) ($request->validated('per_page') ?? self::PER_PAGE))
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $product = Product::query()->listable()->withCardRelations()->where('slug', $slug)->firstOrFail();

        $related = Product::query()
            ->listable()
            ->withCardRelations()
            ->whereKeyNot($product->id)
            ->where('kind', $product->kind)
            // Frames relate by category; lenses and accessories often have none.
            ->when($product->kind === 'frame', fn (Builder $query) => $query->whereHas('categories', fn (Builder $category) => $category->active()->whereKey($product->categories->modelKeys())))
            ->latest()
            ->limit(self::RELATED_LIMIT)
            ->get();

        return response()->json(['data' => [
            ...(new ProductDetailResource($product))->resolve($request),
            'related' => ProductResource::collection($related)->resolve($request),
        ]]);
    }
}
