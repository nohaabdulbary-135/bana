<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\LensAddon;
use App\Models\LensType;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a validated checkout into an order: prices come from the catalog (never from the app), stock is held
 * at one branch inside a transaction so two customers cannot take the same last unit (SRS §5).
 */
class OrderPlacer
{
    /**
     * @param  array<string, mixed>  $data  Validated PlaceOrderRequest input.
     */
    public function place(Customer $customer, array $data): Order
    {
        return DB::transaction(function () use ($customer, $data): Order {
            $address = null;
            if ($data['fulfillment'] === 'delivery') {
                $record = $customer->addresses()->find($data['address_id']);
                $record ?? throw ValidationException::withMessages(['address_id' => 'العنوان غير موجود.']);
                Delivery::reaches($record->city) || throw ValidationException::withMessages(['address_id' => 'لا نوصل إلى هذه المدينة حاليًا.']);
                $address = $record->only(['label', 'city', 'district', 'street', 'notes']);
            }

            $lines = $this->priceLines($customer, $data['items']);
            $branch = $this->holdBranch($data, $lines);
            $currency = Currency::base();
            $method = PaymentMethod::where('key', $data['payment_method'])->firstOrFail();
            $subtotal = $this->subtotal($lines);
            $discount = filled($data['coupon'] ?? null) ? app(CouponDiscount::class)->for($data['coupon'], $customer, $lines, lock: true) : null;
            $items = $subtotal - ($discount['amount'] ?? 0);
            $fee = $data['fulfillment'] === 'delivery' ? Delivery::feeFor($items) : 0;
            // Never charge a fee the customer did not see: it changed since, or their app is too old to show it.
            if ($fee > (int) ($data['delivery_fee'] ?? 0)) {
                throw ValidationException::withMessages(['delivery_fee' => 'تغيّرت رسوم التوصيل. راجع الإجمالي ثم أكّد الطلب.']);
            }
            $total = $items + $fee;

            $order = Order::create([
                'number' => 'TMP-'.Str::random(12),
                'customer_id' => $customer->id,
                'status' => 'pending',
                'fulfillment' => $data['fulfillment'],
                'branch_id' => $branch->id,
                'address' => $address,
                'payment_method' => $method->key,
                'deposit_percent' => $method->deposit_percent,
                'currency_code' => $currency['code'],
                'currency_decimals' => $currency['decimals'],
                'subtotal' => $subtotal,
                'coupon_id' => $discount['coupon']->id ?? null,
                'coupon_code' => $discount['coupon']->code ?? null,
                'discount_amount' => $discount['amount'] ?? 0,
                'delivery_fee' => $fee,
                'deposit_amount' => intdiv($total * $method->deposit_percent, 100),
                'is_estimated' => collect($lines)->contains('is_estimated', true),
                'notes' => $data['notes'] ?? null,
            ]);
            $order->update(['number' => 'BN-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($lines as $line) {
                $order->items()->create(collect($line)->except('variant')->all() + ['product_variant_id' => $line['variant']->id]);
                $order->holds()->create(['product_variant_id' => $line['variant']->id, 'branch_id' => $branch->id, 'quantity' => $line['quantity']]);
            }

            return $order;
        }, 3); // Retried if two orders deadlock on the same stock rows.
    }

    /**
     * Today's prices for this cart, exactly as the order would be priced, and what a code would take off.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{coupon: ?string, subtotal: int, discount: int, lines: list<array{frame_price: int, lens_price: int, addons_price: int}>}
     */
    public function quote(Customer $customer, array $items, ?string $code = null): array
    {
        $lines = $this->priceLines($customer, $items);
        $result = filled($code) ? app(CouponDiscount::class)->for($code, $customer, $lines) : null;

        return [
            'coupon' => $result['coupon']->code ?? null,
            'subtotal' => $this->subtotal($lines),
            'discount' => $result['amount'] ?? 0,
            'lines' => array_map(fn (array $line): array => Arr::only($line, ['frame_price', 'lens_price', 'addons_price']), $lines),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function subtotal(array $lines): int
    {
        return (int) collect($lines)->sum(fn (array $line): int => ($line['frame_price'] + $line['lens_price'] + $line['addons_price']) * $line['quantity']);
    }

    /**
     * Move an order to a new status under a row lock, re-checking the move against the stored status so two staff
     * (or staff and the customer) acting on a stale screen cannot both win. Returns the updated order, or null
     * when the move is no longer allowed.
     *
     * @param  (callable(Order): bool)|null  $allowed  Defaults to Order::canMoveTo($status).
     */
    public function transition(Order $order, string $status, ?callable $allowed = null): ?Order
    {
        return DB::transaction(function () use ($order, $status, $allowed): ?Order {
            $fresh = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! ($allowed !== null ? $allowed($fresh) : $fresh->canMoveTo($status))) {
                return null;
            }

            $fresh->update([
                'status' => $status,
                'cancelled_at' => $status === 'cancelled' ? now() : $fresh->cancelled_at,
                'completed_at' => $status === 'completed' ? now() : $fresh->completed_at,
            ]);

            // Cancel frees the held units; completion also takes them out of the branch stock.
            if (in_array($status, ['cancelled', 'completed'], true)) {
                $this->release($fresh, consume: $status === 'completed');
            }

            return $fresh;
        });
    }

    /**
     * Cancel or complete: release the holds, and on completion take the units out of the branch stock.
     */
    public function release(Order $order, bool $consume): void
    {
        DB::transaction(function () use ($order, $consume): void {
            foreach ($order->holds()->whereNull('released_at')->lockForUpdate()->get() as $hold) {
                if ($consume) {
                    $stock = BranchStock::where('product_variant_id', $hold->product_variant_id)->where('branch_id', $hold->branch_id)->lockForUpdate()->first();
                    $stock?->update(['quantity' => max($stock->quantity - $hold->quantity, 0)]);
                }
                $hold->update(['released_at' => now()]);
            }
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function priceLines(Customer $customer, array $items): array
    {
        $variants = ProductVariant::with('product.brand')->whereIn('id', collect($items)->pluck('variant_id'))->get()->keyBy('id');
        $lines = [];

        foreach ($items as $index => $item) {
            $variant = $variants[$item['variant_id']];
            abort_unless($variant->product?->is_active && $variant->product->brand?->is_active, 422, 'منتج غير متاح.');

            app(Discounts::class)->apply($variant->product, $variant);

            $line = [
                'variant' => $variant,
                'product_name' => $variant->product->name,
                'brand_name' => $variant->product->brand?->name,
                'sku' => $variant->sku,
                'color_name' => $variant->color_name,
                'quantity' => $item['quantity'],
                'frame_price' => $variant->price,
                'lens_name' => null,
                'lens_price' => 0,
                'addons' => null,
                'addons_price' => 0,
                'is_estimated' => false,
                'rx_mode' => 'none',
                'prescription' => null,
                'prescription_id' => null,
            ];

            if ($variant->product->kind === 'contact') {
                $line = [...$line, ...$this->contactLine($customer, $variant, $item, $index)];
            }

            if (! empty($item['lens'])) {
                if ($variant->product->kind !== 'frame') {
                    throw ValidationException::withMessages(["items.{$index}.lens" => 'العدسات الطبية تُركّب في الإطارات فقط.']);
                }
                $line = [...$line, ...$this->priceLens($customer, $item['lens'], $index)];
            }

            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * A contact lens line: the eye and power are written into the line's option name, so every screen that
     * shows the color shows them too. A corrective power is only sold with the customer's saved prescription.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function contactLine(Customer $customer, ProductVariant $variant, array $item, int $index): array
    {
        $eye = ['right' => 'العين اليمنى', 'left' => 'العين اليسرى'][$item['eye'] ?? ''] ?? null;
        $line = ['color_name' => collect([$variant->color_name, $eye, $variant->powerLabel()])->filter()->implode(' · ')];

        if (! $variant->isCorrective()) {
            return $line;
        }

        $saved = $customer->prescriptions()->find($item['prescription_id'] ?? 0);
        if ($saved === null || $saved->status === 'rejected') {
            throw ValidationException::withMessages(["items.{$index}.prescription_id" => 'العدسات اللاصقة الطبية تحتاج وصفة صالحة.']);
        }

        return [...$line, 'rx_mode' => 'saved', 'prescription' => $saved->values, 'prescription_id' => $saved->id];
    }

    /**
     * @param  array<string, mixed>  $lens
     * @return array<string, mixed>
     */
    private function priceLens(Customer $customer, array $lens, int $index): array
    {
        $type = LensType::with('prices')->findOrFail($lens['type_id']);
        $addons = LensAddon::with('typePrices')->whereIn('id', $lens['addon_ids'] ?? [])->get();

        $overPicked = $addons->whereNotIn('group', LensAddon::MULTIPLE_GROUPS)->countBy('group')->filter(fn (int $count): bool => $count > 1);
        if ($overPicked->isNotEmpty()) {
            throw ValidationException::withMessages(["items.{$index}.lens.addon_ids" => 'اختر إضافة واحدة فقط من كل مجموعة.']);
        }

        // «No prescription» keeps the frame's own lenses, so there is no lens origin to choose.
        $required = $type->icon === 'none' && ! $type->requires_prescription ? [] : LensAddon::REQUIRED_GROUPS;
        $missing = LensAddon::active()->whereIn('group', $required)->pluck('group')->unique()->diff($addons->pluck('group'));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(["items.{$index}.lens.addon_ids" => 'اختر '.LensAddon::GROUPS[$missing->first()].'.']);
        }

        $rx = $lens['rx'] ?? null;
        if ($type->requires_prescription && empty($rx['mode'])) {
            throw ValidationException::withMessages(["items.{$index}.lens.rx" => 'هذه العدسة تحتاج وصفة طبية أو متابعة من الفني.']);
        }

        $mode = $rx['mode'] ?? 'none';
        $values = $mode === 'manual' ? $rx['prescription'] : null;
        $prescriptionId = null;

        if ($mode === 'saved') {
            $saved = $customer->prescriptions()->find($rx['prescription_id'])
                ?? throw ValidationException::withMessages(["items.{$index}.lens.rx" => 'الوصفة غير موجودة.']);
            if ($saved->status === 'rejected') {
                throw ValidationException::withMessages(["items.{$index}.lens.rx" => 'هذه الوصفة مرفوضة، أضف وصفة جديدة.']);
            }
            $values = $saved->values;
            $prescriptionId = $saved->id;
        }

        $exact = $values !== null ? $type->priceForPrescription($values) : ($type->requires_prescription ? null : $type->priceFor(null, null));

        // No exact price (prescription to follow, or out of every band): the "from" price, confirmed by staff.
        return [
            'lens_name' => $type->name,
            'lens_price' => $exact ?? $type->priceFrom() ?? 0,
            'addons' => $addons->map(fn (LensAddon $addon): array => ['name' => $addon->name, 'price' => $addon->priceFor($type->id)])->values()->all(),
            'addons_price' => (int) $addons->sum(fn (LensAddon $addon): int => $addon->priceFor($type->id)),
            'is_estimated' => $exact === null,
            'rx_mode' => $mode,
            'prescription' => $values,
            'prescription_id' => $prescriptionId,
            'rx_consented_at' => $mode === 'manual' ? now() : null,
        ];
    }

    /**
     * Pick the branch and make sure it can cover every line, counting what other open orders already hold.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function holdBranch(array $data, array $lines): Branch
    {
        $needed = collect($lines)->groupBy(fn (array $line) => $line['variant']->id)->map(fn ($group) => (int) $group->sum('quantity'))->all();

        // The branch the customer chose; a delivery without a choice goes to the first that has everything.
        $chosen = $data['branch_id'] ?? null;
        $candidates = Branch::active()->when($chosen, fn ($query) => $query->whereKey($chosen))->orderBy('sort_order')->get();

        foreach ($candidates as $branch) {
            if ($branch->missing($needed, lock: true) === []) {
                return $branch;
            }
        }

        throw ValidationException::withMessages(['items' => $chosen
            ? 'بعض القطع غير متوفرة في هذا الفرع بالكمية المطلوبة.'
            : 'بعض القطع غير متوفرة بالكمية المطلوبة حاليًا.']);
    }
}
