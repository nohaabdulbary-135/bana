<x-filament-widgets::widget>
    <div class="bn-hero bn-in">
        <div>
            <h1>{{ $greeting }}، {{ $name }}</h1>
            <p>
                @if ($pending > 0)
                    لديك {{ trans_choice('{1} طلب واحد ينتظر|{2} طلبان ينتظران|[3,10] :count طلبات تنتظر|[11,*] :count طلبًا ينتظر', $pending) }} التأكيد.
                @elseif ($ordersUrl)
                    لا توجد طلبات تنتظر التأكيد الآن.
                @else
                    أهلًا بك في لوحة بانا.
                @endif
            </p>
        </div>
        <div class="bn-btns">
            @if ($ordersUrl)
                <a class="bn-btn bn-btn-main" href="{{ $ordersUrl }}">عرض الطلبات</a>
            @endif
            @if ($storeUrl)
                <a class="bn-btn bn-btn-line" href="{{ $storeUrl }}" target="_blank" rel="noopener">فتح المتجر</a>
            @endif
        </div>
    </div>
</x-filament-widgets::widget>
