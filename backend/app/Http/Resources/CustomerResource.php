<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'name' => $this->name,
            'offers_opt_in' => (bool) $this->offers_opt_in,
            // The account goes by itself once the open orders finish.
            'deletion_pending' => $this->deletion_requested_at !== null,
        ];
    }
}
