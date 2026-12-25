<x-filament-widgets::widget>
    <div class="bn-grid">
        @foreach ($cards as $card)
            <a href="{{ $card['url'] }}" @class(['bn-card bn-in', 'bn-warn' => $card['warn']]) style="--i: {{ $loop->iteration }}">
                <span class="bn-icon">@svg($card['icon'])</span>
                <div class="bn-num">{{ $card['count'] }}</div>
                <div>{{ $card['label'] }}</div>
            </a>
        @endforeach
    </div>
</x-filament-widgets::widget>
