<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Orders → Excel for the accounting system (SRS §5): one row per order line, amounts in whole currency units.
 * Contains no medical data (no prescription values, only whether one was attached). Change the columns here
 * once the accounting system's real import file is known.
 */
class OrdersExporter
{
    public const HEADERS = [
        'رقم الطلب', 'التاريخ', 'الحالة', 'العميل', 'الجوال', 'الفرع', 'الاستلام', 'طريقة الدفع',
        'sku', 'المنتج', 'اللون', 'الكمية', 'سعر الإطار', 'العدسة', 'سعر العدسة', 'الإضافات', 'سعر الإضافات',
        'إجمالي السطر', 'العملة', 'العربون المطلوب (الطلب)', 'سعر تقديري', 'الكوبون', 'خصم الكوبون (الطلب)', 'رسوم التوصيل (الطلب)', 'إجمالي الطلب بعد الخصم والتوصيل',
    ];

    /**
     * @param  Builder<Order>  $orders  Already scoped to what the user may see and to the chosen filters.
     */
    public function write(Builder $orders, string $path): int
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(self::HEADERS));

        $methods = PaymentMethod::pluck('name', 'key');
        $rows = 0;

        $orders->with(['customer', 'branch', 'items'])->orderBy('id')->chunkById(200, function ($chunk) use ($writer, $methods, &$rows): void {
            foreach ($chunk as $order) {
                foreach ($order->items as $item) {
                    $writer->addRow(Row::fromValues($this->row($order, $item, $methods->all())));
                    $rows++;
                }
            }
        });

        $writer->close();

        return $rows;
    }

    /**
     * @param  array<string, string>  $methods
     * @return list<string|int|float>
     */
    private function row(Order $order, OrderItem $item, array $methods): array
    {
        $factor = 10 ** $order->currency_decimals;

        return array_map($this->safe(...), [
            $order->number,
            $order->created_at->format('Y-m-d H:i'),
            Order::STATUSES[$order->status] ?? $order->status,
            $order->customer->name ?? '',
            $order->customer->phone,
            $order->branch->name,
            Order::FULFILLMENTS[$order->fulfillment] ?? $order->fulfillment,
            $methods[$order->payment_method] ?? $order->payment_method,
            $item->sku,
            $item->product_name,
            $item->color_name,
            $item->quantity,
            $item->frame_price / $factor,
            $item->lens_name ?? '',
            $item->lens_price / $factor,
            collect($item->addons ?? [])->pluck('name')->implode('، '),
            $item->addons_price / $factor,
            $item->unitTotal() * $item->quantity / $factor,
            $order->currency_code,
            $order->deposit_amount / $factor,
            $order->is_estimated || $item->is_estimated ? 'نعم' : 'لا',
            $order->coupon_code ?? '',
            $order->discount_amount / $factor,
            $order->delivery_fee / $factor,
            $order->total() / $factor,
        ]);
    }

    /**
     * Stop formula injection. OpenSpout turns only strings starting with `=` into formula cells (Cell::fromValue);
     * every other string is written as a typed text cell, so `+966…` phones stay intact.
     */
    private function safe(string|int|float $value): string|int|float
    {
        return is_string($value) && str_starts_with($value, '=') ? "'".$value : $value;
    }
}
