<x-filament-widgets::widget class="bn-fill">
    <div class="bn-card bn-fill bn-in" style="--i: 5">
        <div class="bn-title">
            <h2>مبيعات آخر 7 أيام</h2>
            <a href="{{ $reportsUrl }}">التقارير</a>
        </div>
        @if ($best === 0)
            <p class="bn-muted">لا توجد طلبات مكتملة في آخر 7 أيام. تُحسب المبيعات عند تسليم الطلب.</p>
        @else
            <div class="bn-num" style="margin-top: 0"><bdi>{{ $total }}</bdi></div>
            <p class="bn-muted" style="margin-bottom: 1rem">الطلبات المكتملة: {{ $orders }}</p>
            <div class="bn-bars">
                @foreach ($days as $day)
                    <div @class(['bn-best' => $day['total'] === $best]) title="{{ $day['name'] }}: {{ $day['amount'] }}">
                        <i style="height: {{ $day['height'] }}%; --i: {{ $loop->iteration }}" aria-hidden="true"></i>
                        <span>{{ $day['name'] }}<span class="fi-sr-only">: {{ $day['amount'] }}</span></span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
