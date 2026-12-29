<?php

namespace App\Services;

use App\Http\Resources\PublicFileUrl;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockHold;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;

/**
 * The sales report of the panel: one list of sections, shown on the page and written to Excel.
 * A sale is a completed order, dated by its completion, in the business's timezone. No medical data.
 *
 * Money cells are integers in the smallest unit; `money` lists their column numbers.
 *
 * shortcut: totals are added up in PHP so SQLite and MariaDB agree; move to SQL if a period grows past
 * tens of thousands of orders.
 */
class SalesReport
{
    /** Line sections add up line prices; the coupon is taken off the whole order, so they sum to more than the totals. */
    private const BEFORE_COUPON = 'المبيعات قبل خصم الكوبون';

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    /** @var array{code: string, decimals: int} */
    public readonly array $currency;

    /**
     * @param  string  $from  First day, Y-m-d, in the business's timezone.
     * @param  string  $to  Last day, included.
     * @param  int|null  $branchId  One branch, or all of them.
     */
    public function __construct(string $from, string $to, private readonly ?int $branchId = null, private readonly bool $withCustomers = true)
    {
        $zone = config('bana.timezone');
        $this->from = CarbonImmutable::parse($from, $zone)->startOfDay();
        $this->to = CarbonImmutable::parse($to, $zone)->endOfDay();
        $this->currency = Currency::base();
    }

    /**
     * @return list<array{title: string, headers: list<string>, rows: list<list<mixed>>, money: list<int>}>
     */
    public function sections(): array
    {
        $sales = $this->sales($this->from, $this->to);
        $payments = PaymentMethod::pluck('name', 'key');
        $days = (int) $this->from->diffInDays($this->to) + 1;
        $previous = $this->sales($this->from->subDays($days), $this->from->subSecond());
        $placed = $this->scoped(Order::query())->whereBetween('created_at', $this->utc($this->from, $this->to))->get(['id', 'status', 'branch_id', 'currency_code']);
        $lines = $sales->flatMap(fn (Order $order) => $order->items);

        return array_values(array_filter([
            $this->summary($sales, $previous),
            $this->overTime($sales, $days),
            $this->branches($sales, $placed),
            ...$this->products($lines),
            $this->grouped('الماركات', 'الماركة', $lines, fn (OrderItem $line): string => $line->brand_name ?? '—'),
            $this->grouped('الأقسام', 'القسم', $lines, fn (OrderItem $line): string => Product::KINDS[$line->variant?->product?->kind ?? 'frame']),
            ...$this->lenses($lines),
            $this->orderGroups('طرق الدفع', 'طريقة الدفع', $sales, fn (Order $order): string => $payments[$order->payment_method] ?? $order->payment_method),
            $this->orderGroups('التوصيل والاستلام', 'الطريقة', $sales, fn (Order $order): string => Order::FULFILLMENTS[$order->fulfillment] ?? $order->fulfillment),
            $this->coupons($sales),
            $this->statuses($placed),
            ...($this->withCustomers ? $this->customers($sales) : []),
            $this->stock(),
            $this->unsold($lines),
        ]));
    }

    /** How many orders in the period are left out of the money figures because they were placed in another currency. */
    public function otherCurrencyOrders(): int
    {
        return $this->scoped(Order::query())->where('status', 'completed')->where('currency_code', '!=', $this->currency['code'])
            ->whereBetween('completed_at', $this->utc($this->from, $this->to))->count();
    }

    /**
     * Sales of each day of the period.
     *
     * @return list<array{date: string, orders: int, total: int}>
     */
    public function daily(): array
    {
        $rows = $this->overTime($this->sales($this->from, $this->to), 1)['rows'];

        return array_map(fn (array $row): array => ['date' => $row[0], 'orders' => $row[1], 'total' => $row[2]], $rows);
    }

    /**
     * The products sold most by count, their colors and powers together.
     *
     * @return list<array{name: string, quantity: int, image_url: string|null}>
     */
    public function topProducts(int $limit): array
    {
        return $this->sales($this->from, $this->to)->flatMap(fn (Order $order) => $order->items)
            ->groupBy(fn (OrderItem $line): string => $line->variant ? "id-{$line->variant->product_id}" : "name-{$line->product_name}")
            ->map(fn ($lines): array => [
                'name' => $lines->last()->product_name,
                'quantity' => (int) $lines->sum('quantity'),
                'image_url' => PublicFileUrl::for(LightImages::small($lines->pluck('variant.image_path')->filter()->first())),
            ])
            ->sortByDesc('quantity')->take($limit)->values()->all();
    }

    public function money(int $amount): string
    {
        return number_format($amount / 10 ** $this->currency['decimals'], $this->currency['decimals']).' '.$this->currency['code'];
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function scoped(Builder $query): Builder
    {
        return $query->when($this->branchId, fn (Builder $q) => $q->where('branch_id', $this->branchId));
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function utc(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [$from->utc(), $to->utc()];
    }

    /**
     * @return Collection<int, Order>
     */
    private function sales(CarbonImmutable $from, CarbonImmutable $to)
    {
        return $this->scoped(Order::query())
            ->where('status', 'completed')
            ->where('currency_code', $this->currency['code'])
            ->whereBetween('completed_at', $this->utc($from, $to))
            // Only what the report adds up: a year is thousands of orders, and the prescriptions stay out of it.
            ->with([
                'items:id,order_id,product_variant_id,product_name,brand_name,sku,color_name,quantity,frame_price,lens_name,lens_price,addons,addons_price',
                'items.variant:id,product_id,sku,color_name,sph,cyl,axis,add_power,image_path',
                'items.variant.product:id,kind',
            ])
            ->get();
    }

    private function section(string $title, array $headers, iterable $rows, array $money = []): array
    {
        return ['title' => $title, 'headers' => $headers, 'rows' => collect($rows)->values()->all(), 'money' => $money];
    }

    private function summary($sales, $previous): array
    {
        $figures = fn ($orders): array => [
            (int) $orders->sum(fn (Order $o): int => $o->total()),
            $orders->count(),
            $orders->count() ? intdiv((int) $orders->sum(fn (Order $o): int => $o->total()), $orders->count()) : 0,
            (int) $orders->sum(fn (Order $order) => $order->items->sum('quantity')),
            (int) $orders->sum('delivery_fee'),
        ];
        [$now, $before] = [$figures($sales), $figures($previous)];
        $change = fn (int $a, int $b): string => $b === 0 ? '—' : sprintf('%+d%%', (int) round(($a - $b) / $b * 100));

        // Amounts are formatted here: this table mixes money and counts.
        $rows = [];
        foreach (['إجمالي المبيعات', 'عدد الطلبات', 'متوسط قيمة الطلب', 'القطع المباعة', 'رسوم التوصيل (ضمن الإجمالي)'] as $i => $label) {
            $show = in_array($i, [0, 2, 4], true) ? $this->money(...) : fn (int $n): int => $n;
            $rows[] = [$label, $show($now[$i]), $show($before[$i]), $change($now[$i], $before[$i])];
        }

        return $this->section('الملخص', ['المؤشر', 'الفترة المختارة', 'الفترة السابقة', 'التغير'], $rows);
    }

    private function overTime($sales, int $days): array
    {
        $format = $days > 62 ? 'Y-m' : 'Y-m-d';
        $zone = config('bana.timezone');
        $by = $sales->groupBy(fn (Order $order) => $order->completed_at->setTimezone($zone)->format($format));

        $rows = [];
        for ($day = $this->from; $day <= $this->to; $day = $days > 62 ? $day->startOfMonth()->addMonth() : $day->addDay()) {
            $orders = $by->get($day->format($format), collect());
            $rows[] = [$day->format($format), $orders->count(), (int) $orders->sum(fn (Order $o): int => $o->total())];
        }

        return $this->section('المبيعات عبر الزمن', [$days > 62 ? 'الشهر' : 'اليوم', 'الطلبات', 'المبيعات'], $rows, [2]);
    }

    private function branches($sales, $placed): array
    {
        [$salesBy, $placedBy] = [$sales->groupBy('branch_id'), $placed->groupBy('branch_id')];
        $rows = Branch::query()->when($this->branchId, fn (Builder $q) => $q->whereKey($this->branchId))->get()
            ->map(function (Branch $branch) use ($salesBy, $placedBy): array {
                $orders = $salesBy->get($branch->id, collect());
                $all = $placedBy->get($branch->id, collect());
                $total = (int) $orders->sum(fn (Order $o): int => $o->total());

                return [
                    $branch->name,
                    $total,
                    $orders->count(),
                    $orders->count() ? intdiv($total, $orders->count()) : 0,
                    $all->count() ? round($all->where('status', 'cancelled')->count() / $all->count() * 100).'%' : '—',
                ];
            })
            ->sortByDesc(1);

        return $this->section('الفروع', ['الفرع', 'المبيعات', 'الطلبات', 'متوسط الطلب', 'نسبة الإلغاء'], $rows, [1, 3]);
    }

    private function products($lines): array
    {
        $rows = $lines->groupBy('sku')->map(function ($group, $sku): array {
            $line = $group->first();
            $variant = $line->variant;
            // A contact lens line's option also names the eye: group by the catalog's own wording.
            $option = $variant ? collect([$variant->color_name, $variant->powerLabel()])->filter()->implode(' · ') : $line->color_name;

            return [(string) $sku, $line->product_name, $option, (int) $group->sum('quantity'), (int) $group->sum(fn (OrderItem $l) => $l->unitTotal() * $l->quantity)];
        });
        $headers = ['رمز الصنف', 'المنتج', 'اللون / الخيار', 'العدد', self::BEFORE_COUPON];

        return [
            $this->section('الأكثر مبيعًا بالعدد', $headers, $rows->sortByDesc(3), [4]),
            $this->section('الأكثر مبيعًا بالمبلغ', $headers, $rows->sortByDesc(4), [4]),
        ];
    }

    private function grouped(string $title, string $label, $lines, callable $key): array
    {
        $rows = $lines->groupBy($key)->map(fn ($group, $name): array => [(string) $name, (int) $group->sum('quantity'), (int) $group->sum(fn (OrderItem $l) => $l->unitTotal() * $l->quantity)]);

        return $this->section($title, [$label, 'العدد', self::BEFORE_COUPON], $rows->sortByDesc(2), [2]);
    }

    private function lenses($lines): array
    {
        $withLens = $lines->filter(fn (OrderItem $l): bool => filled($l->lens_name));
        $types = $withLens->groupBy('lens_name')->map(fn ($g, $name): array => [(string) $name, (int) $g->sum('quantity'), (int) $g->sum(fn (OrderItem $l) => $l->lens_price * $l->quantity)]);
        $addons = $lines->flatMap(fn (OrderItem $l) => collect($l->addons ?? [])->map(fn (array $a): array => ['name' => $a['name'], 'quantity' => $l->quantity, 'total' => $a['price'] * $l->quantity]))
            ->groupBy('name')->map(fn ($g, $name): array => [(string) $name, (int) $g->sum('quantity'), (int) $g->sum('total')]);

        return [
            $this->section('أنواع العدسات', ['نوع العدسة', 'العدد', self::BEFORE_COUPON], $types->sortByDesc(1), [2]),
            $this->section('خيارات إضافية للعدسة', ['الخيار', 'العدد', self::BEFORE_COUPON], $addons->sortByDesc(1), [2]),
        ];
    }

    private function orderGroups(string $title, string $label, $sales, callable $key): array
    {
        $rows = $sales->groupBy($key)->map(fn ($group, $name): array => [(string) $name, $group->count(), (int) $group->sum(fn (Order $o): int => $o->total())]);

        return $this->section($title, [$label, 'الطلبات', 'المبيعات'], $rows->sortByDesc(2), [2]);
    }

    private function coupons($sales): array
    {
        $rows = $sales->whereNotNull('coupon_code')->groupBy('coupon_code')
            ->map(fn ($group, $code): array => [(string) $code, $group->count(), (int) $group->sum('discount_amount'), (int) $group->sum(fn (Order $o): int => $o->total())]);

        return $this->section('الكوبونات', ['الرمز', 'الطلبات', 'الخصم', 'المبيعات بعد الخصم'], $rows->sortByDesc(3), [2, 3]);
    }

    private function statuses($placed): array
    {
        $rows = collect(Order::STATUSES)->map(function (string $name, string $status) use ($placed): array {
            $count = $placed->where('status', $status)->count();

            return [$name, $count, $placed->count() ? round($count / $placed->count() * 100).'%' : '—'];
        });

        return $this->section('حالة الطلبات المنشأة في الفترة', ['الحالة', 'الطلبات', 'النسبة'], $rows);
    }

    private function customers($sales): array
    {
        $by = $sales->groupBy('customer_id');
        $new = Customer::query()
            ->whereBetween('created_at', $this->utc($this->from, $this->to))
            // Under one branch, only those who ordered from it.
            ->when($this->branchId, fn (Builder $q) => $q->whereHas('orders', fn (Builder $o) => $this->scoped($o)))
            ->count();
        $people = Customer::whereIn('id', $by->keys())->get(['id', 'name', 'phone'])->keyBy('id');
        $top = $by->map(fn ($orders, $id): array => [$people[$id]->name ?? '—', $people[$id]->phone ?? '—', $orders->count(), (int) $orders->sum(fn (Order $o): int => $o->total())])
            ->sortByDesc(3)->take(10);

        return [
            $this->section('العملاء', ['المؤشر', 'العدد'], [
                ['عملاء جدد', $new],
                ['عملاء اشتروا في الفترة', $by->count()],
                ['اشتروا أكثر من مرة', $by->filter(fn ($orders) => $orders->count() > 1)->count()],
            ]),
            $this->section('أعلى 10 عملاء', ['العميل', 'الجوال', 'الطلبات', 'المشتريات'], $top, [3]),
        ];
    }

    /** As of now, not of the period: what can still be sold, after open orders' holds and the safety stock. */
    private function stock(): array
    {
        $safety = Setting::safetyStock();
        $low = Setting::lowStock();
        $held = StockHold::query()->whereNull('released_at')->selectRaw('product_variant_id, branch_id, sum(quantity) as total')->groupBy('product_variant_id', 'branch_id');

        // Every color in every branch can be hundreds of thousands of rows: the database picks the low ones.
        $stocks = BranchStock::query()->toBase()
            ->join('branches', 'branches.id', '=', 'branch_stock.branch_id')
            ->join('product_variants', 'product_variants.id', '=', 'branch_stock.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoinSub($held, 'held', fn (JoinClause $join) => $join->on('held.product_variant_id', '=', 'branch_stock.product_variant_id')->on('held.branch_id', '=', 'branch_stock.branch_id'))
            ->where('branches.is_active', true)->where('product_variants.is_active', true)->where('products.is_active', true)
            ->when($this->branchId, fn ($q) => $q->where('branch_stock.branch_id', $this->branchId))
            ->whereRaw('branch_stock.quantity <= coalesce(held.total, 0) + ?', [$safety + $low])
            ->orderBy('branch_stock.id')
            ->select('branches.name as branch', 'branch_stock.product_variant_id', 'branch_stock.quantity')->selectRaw('coalesce(held.total, 0) as held');
        $variants = ProductVariant::query()->with('product:id,name')->where('is_active', true)->get(['id', 'product_id', 'sku', 'color_name', 'sph', 'cyl', 'axis', 'add_power'])
            ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => [$variant->sku, $variant->product?->name, $variant->displayName()]]);

        $rows = [];
        foreach ($stocks->cursor() as $stock) {
            $available = max((int) $stock->quantity - (int) $stock->held - $safety, 0);
            $rows[] = [$stock->branch, ...$variants[$stock->product_variant_id], $available, $available === 0 ? 'نفد' : 'قارب على النفاد'];
        }
        usort($rows, fn (array $a, array $b): int => $a[4] <=> $b[4]);

        return $this->section('المخزون: نفد أو قارب على النفاد (الآن)', ['الفرع', 'رمز الصنف', 'المنتج', 'اللون / الخيار', 'المتاح', 'الحالة'], $rows);
    }

    private function unsold($lines): array
    {
        $sold = $lines->map(fn (OrderItem $l) => $l->variant?->product_id)->filter()->unique();
        $rows = Product::query()->where('is_active', true)->whereNotIn('id', $sold)->with('brand')->orderBy('name')->get()
            ->map(fn (Product $p): array => [$p->name, $p->brand?->name ?? '—', Product::KINDS[$p->kind]]);

        return $this->section('منتجات لم تُبع في الفترة', ['المنتج', 'الماركة', 'القسم'], $rows);
    }
}
