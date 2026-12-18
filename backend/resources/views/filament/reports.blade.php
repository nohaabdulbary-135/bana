<x-filament-panels::page>
    @php
        $report = $this->report();
        $sections = $report->sections();
        [$from, $to] = $this->range();
        $others = $report->otherCurrencyOrders();
    @endphp

    {{-- Plain CSS: the panel ships only its own classes. --}}
    <style>
        .rp-filters { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; }
        .rp-filters label { display: flex; flex-direction: column; gap: .25rem; font-size: .8rem; min-width: 11rem; }
        .rp-scroll { overflow-x: auto; }
        .rp-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .rp-table th, .rp-table td { text-align: start; padding: .5rem .75rem; border-bottom: 1px solid rgba(128,128,128,.2); white-space: nowrap; }
        .rp-table th { font-weight: 600; }
        .rp-bars { display: flex; align-items: flex-end; gap: 2px; height: 10rem; margin-bottom: 1rem; direction: rtl; }
        .rp-bars i { flex: 1; background: var(--primary-500); border-radius: 3px 3px 0 0; min-height: 1px; }
        .rp-muted { font-size: .8rem; opacity: .7; }
    </style>

    <x-filament::section>
        <div class="rp-filters">
            <label>الفترة
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="period">
                        @foreach (\App\Filament\Pages\Reports::PERIODS as $key => $name)
                            <option value="{{ $key }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if ($period === 'custom')
                <label>من
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
                </label>
                <label>إلى
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
                </label>
            @endif
            <label>الفرع
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="branch">
                        @unless (auth()->user()->restrictedBranchId())
                            <option value="">كل الفروع</option>
                        @endunless
                        @foreach ($this->branchOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>
        <p class="rp-muted" style="margin-top:.75rem">
            من <bdi>{{ $from }}</bdi> إلى <bdi>{{ $to }}</bdi>. المبيعات هي الطلبات المكتملة، بتاريخ اكتمالها.
            @if ($others) ولا تشمل المبالغ {{ $others }} طلبًا بعملة أخرى. @endif
        </p>
    </x-filament::section>

    <div wire:loading.class="opacity-50" style="display:flex;flex-direction:column;gap:1.5rem">
        @foreach ($sections as $section)
            {{-- The long lists start closed and show their first rows; Excel has everything. --}}
            <x-filament::section wire:key="rp-{{ $loop->index }}" :heading="$section['title']" collapsible :collapsed="$loop->index > 3">
                @if ($section['title'] === 'المبيعات عبر الزمن')
                    @php $peak = max(1, ...array_column($section['rows'], 2)); @endphp
                    <div class="rp-bars">
                        @foreach ($section['rows'] as $row)
                            <i style="height: {{ round($row[2] / $peak * 100, 1) }}%" title="{{ $row[0] }}: {{ $report->money($row[2]) }}"></i>
                        @endforeach
                    </div>
                @endif

                @php
                    $rows = $section['title'] === 'المبيعات عبر الزمن' ? array_values(array_filter($section['rows'], fn ($row) => $row[1] > 0)) : $section['rows'];
                    $limit = $section['title'] === 'المبيعات عبر الزمن' ? 62 : 20;
                @endphp
                @if ($rows === [])
                    <p class="rp-muted">لا توجد بيانات في هذه الفترة.</p>
                @else
                    <div class="rp-scroll">
                        <table class="rp-table">
                            <thead>
                                <tr>@foreach ($section['headers'] as $header)<th>{{ $header }}</th>@endforeach</tr>
                            </thead>
                            <tbody>
                                @foreach (array_slice($rows, 0, $limit) as $row)
                                    <tr>
                                        @foreach ($row as $i => $cell)
                                            <td><bdi>{{ in_array($i, $section['money'], true) ? $report->money($cell) : $cell }}</bdi></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($rows) > $limit)
                        <p class="rp-muted">يظهر أول {{ $limit }} من {{ count($rows) }}. الباقي في ملف Excel.</p>
                    @endif
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
