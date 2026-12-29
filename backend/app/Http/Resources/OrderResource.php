<?php

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the customer sees of an order. The prescription is never included.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => Order::STATUSES[$this->status],
            'fulfillment' => $this->fulfillment,
            'branch' => ['name' => $this->branch->name, 'city' => $this->branch->city, 'address' => $this->branch->address],
            'address' => $this->address,
            'payment_method' => $this->payment_method,
            'currency' => ['code' => $this->currency_code, 'decimals' => $this->currency_decimals],
            'subtotal' => $this->subtotal,
            'coupon_code' => $this->coupon_code,
            'discount_amount' => (int) $this->discount_amount,
            'delivery_fee' => (int) $this->delivery_fee,
            'total' => $this->total(),
            'deposit_percent' => $this->deposit_percent,
            'deposit_amount' => $this->deposit_amount,
            'paid_amount' => $this->paidAmount(),
            'remaining_amount' => $this->remainingAmount(),
            'due_now' => $this->dueNow(),
            // How the latest online attempt ended: paid, pending, failed, or null when there was none.
            // A payment staff must review is still being settled, as far as the customer can tell.
            'online_payment' => (fn (?string $status): ?string => $status === 'review' ? 'pending' : $status)(
                $this->payments->whereNotNull('provider')->sortByDesc('id')->first()?->status,
            ),
            'is_estimated' => $this->is_estimated,
            'notes' => $this->notes,
            'can_cancel' => $this->isCancellableByCustomer(),
            'created_at' => $this->created_at->toIso8601String(),
            'items' => $this->items->loadMissing('variant.product')->map(fn ($item): array => [
                'kind' => $item->variant?->product?->kind ?? 'frame',
                'product_name' => $item->product_name,
                'brand_name' => $item->brand_name,
                'color_name' => $item->color_name,
                'quantity' => $item->quantity,
                'frame_price' => $item->frame_price,
                'lens_name' => $item->lens_name,
                'lens_price' => $item->lens_price,
                'addons' => $item->addons ?? [],
                'addons_price' => $item->addons_price,
                'is_estimated' => $item->is_estimated,
                'rx_mode' => $item->rx_mode,
            ])->values(),
        ];
    }
}
