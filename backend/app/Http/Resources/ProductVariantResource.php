<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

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
            'image_url' => $this->image_path ? Storage::disk('public')->url($this->image_path) : null,
            'price' => $this->price,
            'compare_at_price' => $this->compare_at_price,
            // True when active branches hold at least one unit (stock_total comes from Product::withCardRelations).
            'in_stock' => (int) ($this->stock_total ?? 0) > 0,
        ];
    }
}
