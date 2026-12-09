<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Product card: the first variant with an image is the cover; the price shown is the lowest variant price.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $variants = ProductVariantResource::collection($this->variants)->resolve($request);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'brand' => [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ],
            'category_slugs' => $this->categories->pluck('slug')->values(),
            'image_url' => collect($variants)->pluck('image_url')->filter()->first(),
            'price' => $this->variants->min('price'),
            'variants' => $variants,
        ];
    }
}
