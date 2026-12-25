<x-filament-widgets::widget>
    <div class="bn-card bn-in" style="--i: 7">
        <div class="bn-title">
            <h2>آخر الطلبات</h2>
            @if ($orders->isNotEmpty())
                <a href="{{ $allUrl }}">عرض الكل</a>
            @endif
        </div>
        @if ($orders->isEmpty())
            <p class="bn-muted">لا توجد طلبات بعد. يظهر هنا كل طلب جديد فور وصوله.</p>
        @else
            <div class="bn-list">
                @foreach ($orders as $order)
                    <a href="{{ \App\Filament\Resources\Orders\OrderResource::getUrl('view', ['record' => $order]) }}">
                        <span class="bn-grow">
                            <strong><bdi>{{ $order->number }}</bdi></strong>
                            <span class="bn-muted" style="display: block">{{ $order->customer?->name ?? 'عميل' }} · {{ $order->branch?->name }} · {{ $order->created_at->diffForHumans() }}</span>
                        </span>
                        <bdi>{{ $order->money($order->total()) }}</bdi>
                        <span class="bn-chip bn-chip-{{ $order->status }}">{{ \App\Models\Order::STATUSES[$order->status] ?? $order->status }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
