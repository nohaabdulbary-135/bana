<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use App\Services\LightImages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductVariant
 */
class ProductVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'color_name' => $this->color_name,
            'color_hex' => $this->color_hex,
            'sph' => $this->sph,
            'cyl' => $this->cyl,
            'axis' => $this->axis,
            'add' => $this->add_power,
            'image_url' => PublicFileUrl::for($this->image_path),
            // For lists and the cart.
            'thumb_url' => PublicFileUrl::for(LightImages::small($this->image_path)),
            'price' => $this->price,
            'compare_at_price' => $this->compare_at_price,
            // True when active branches hold at least one unit (stock_total comes from Product::withCardRelations).
            'in_stock' => (int) ($this->stock_total ?? 0) > 0,
        ];
    }
}
