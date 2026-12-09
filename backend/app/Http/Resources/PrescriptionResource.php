<?php

namespace App\Http\Resources;

use App\Models\Prescription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the owner sees of a prescription (their own data; staff access goes through the audited panel).
 *
 * @mixin Prescription
 */
class PrescriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $review = $this->reviews->sortByDesc('id')->first();

        return [
            'id' => $this->id,
            'label' => $this->label,
            'status' => $this->status,
            'status_label' => Prescription::STATUSES[$this->status],
            'values' => $this->values,
            'has_image' => $this->image_path !== null,
            'review_notes' => $this->status === 'rejected' ? $review?->notes : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
