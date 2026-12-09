<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in customer's favorites. Only products that can still be shown are listed.
 */
class FavoriteController extends Controller
{
    private const MAX = 200;

    public function index(Request $request): JsonResponse
    {
        $ids = $this->customer($request)->favorites()->latest('id')->pluck('product_id');
        $products = Product::query()->listable()->withCardRelations()->whereKey($ids)->get()->sortBy(fn (Product $p) => $ids->search($p->id))->values();

        return response()->json(['data' => ProductResource::collection($products)->resolve($request)]);
    }

    /**
     * Idempotent: adding twice keeps one row.
     */
    public function store(Request $request, int $product): JsonResponse
    {
        $customer = $this->customer($request);
        Product::query()->listable()->findOrFail($product);

        if ($customer->favorites()->count() < self::MAX) {
            $customer->favorites()->firstOrCreate(['product_id' => $product]);
        }

        return response()->json(null, 204);
    }

    public function destroy(Request $request, int $product): JsonResponse
    {
        $this->customer($request)->favorites()->where('product_id', $product)->delete();

        return response()->json(null, 204);
    }

    private function customer(Request $request): Customer
    {
        /** @var Customer */
        return $request->user('customer');
    }
}
