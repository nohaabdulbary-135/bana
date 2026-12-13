<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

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
        $variants = ProductVariantResource::collection($this->listedVariants())->resolve($request);
        $cheapest = $this->availableVariants()->sortBy('price')->first();
        $discountPercent = $this->discountPercent($cheapest?->price, $cheapest?->compare_at_price);

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'name' => $this->name,
            'slug' => $this->slug,
            'brand' => [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ],
            'category_slugs' => $this->categories->pluck('slug')->values(),
            'image_url' => collect($variants)->pluck('image_url')->filter()->first(),
            'price' => $cheapest?->price,
            'compare_at_price' => $discountPercent ? $cheapest->compare_at_price : null,
            'discount_percent' => $discountPercent,
            // Display order of the card badges; labels and styles live in the app.
            'badges' => array_values(array_filter([
                $discountPercent ? 'sale' : null,
                $this->is_new ? 'new' : null,
                $this->is_bestseller ? 'bestseller' : null,
            ])),
            'variants' => $variants,
        ];
    }

    /**
     * Sold-out lenses and accessories are not offered; frames keep all their colors.
     *
     * @return Collection<int, ProductVariant>
     */
    protected function availableVariants(): Collection
    {
        return $this->kind === 'frame' ? $this->variants : $this->variants->filter(fn (ProductVariant $variant): bool => (int) $variant->stock_total > 0)->values();
    }

    /**
     * A card only needs one variant per color: a contact lens may have a hundred powers of each.
     *
     * @return Collection<int, ProductVariant>
     */
    protected function listedVariants(): Collection
    {
        return $this->kind === 'contact' ? $this->availableVariants()->unique('color_name')->values() : $this->availableVariants();
    }

    /**
     * Whole-number discount, or null when there is no real reduction.
     */
    private function discountPercent(?int $price, ?int $compareAt): ?int
    {
        if (! $price || ! $compareAt || $compareAt <= $price) {
            return null;
        }

        return (int) round(($compareAt - $price) / $compareAt * 100);
    }
}
