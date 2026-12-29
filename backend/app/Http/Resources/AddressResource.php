<?php

namespace App\Http\Resources;

use App\Models\Address;
use App\Services\Delivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Address
 */
class AddressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'city' => $this->city,
            'district' => $this->district,
            'street' => $this->street,
            'notes' => $this->notes,
            'deliverable' => Delivery::reaches($this->city),
            'is_default' => $this->is_default,
        ];
    }
}
