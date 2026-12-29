<?php

namespace App\Http\Resources;

use App\Models\Brand;
use App\Services\LightImages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Brand
 */
class BrandResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'tagline' => $this->tagline,
            'logo_url' => PublicFileUrl::for(LightImages::small($this->logo_path)),
        ];
    }
}
