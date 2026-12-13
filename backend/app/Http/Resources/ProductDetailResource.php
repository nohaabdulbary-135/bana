<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Product page: the card fields plus description, frame details, categories and the full brand.
 * Expects the relations loaded by Product::withCardRelations().
 *
 * @mixin Product
 */
class ProductDetailResource extends ProductResource
{
    /** The product page offers every power. */
    protected function listedVariants(): Collection
    {
        return $this->availableVariants();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'brand' => (new BrandResource($this->brand))->resolve($request),
            'description' => $this->description,
            'shape' => $this->shape,
            'material' => $this->material,
            'wear_period' => $this->wear_period,
            'lens_design' => $this->lens_design,
            'pack_size' => $this->pack_size,
            'size' => [
                'lens_width' => $this->lens_width,
                'bridge_width' => $this->bridge_width,
                'temple_length' => $this->temple_length,
            ],
            'categories' => CategoryResource::collection($this->categories)->resolve($request),
        ];
    }
}
