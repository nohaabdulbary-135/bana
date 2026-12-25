<x-filament-widgets::widget class="bn-fill">
    <div class="bn-card bn-fill bn-in" style="--i: 6">
        <div class="bn-title"><h2>الأكثر مبيعًا في آخر 30 يومًا</h2></div>
        @if ($products === [])
            <p class="bn-muted">تظهر هنا أكثر منتجاتك مبيعًا بعد أول طلب مكتمل.</p>
        @else
            <div class="bn-list">
                @foreach ($products as $product)
                    <div>
                        <span class="bn-icon">
                            @if ($product['image_url'])
                                <img src="{{ $product['image_url'] }}" alt="" loading="lazy">
                            @else
                                @svg('heroicon-o-cube')
                            @endif
                        </span>
                        <span class="bn-grow">{{ $product['name'] }}</span>
                        <span class="bn-muted">العدد: {{ $product['quantity'] }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
