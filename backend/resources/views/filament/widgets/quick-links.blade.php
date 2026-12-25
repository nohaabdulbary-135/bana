<x-filament-widgets::widget>
    <div class="bn-grid">
        @foreach ($links as [$label, $icon, $url])
            <a href="{{ $url }}" class="bn-card bn-quick bn-in" style="--i: {{ $loop->iteration + 7 }}">
                <span class="bn-icon">@svg($icon)</span>
                {{ $label }}
            </a>
        @endforeach
    </div>
    @if ($store !== [])
        <p class="bn-muted" style="margin-top: 1rem">
            {{ collect($store)->map(fn (int $count, string $label): string => "{$label}: {$count}")->implode(' · ') }}
        </p>
    @endif
</x-filament-widgets::widget>
