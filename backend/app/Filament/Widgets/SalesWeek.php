<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Reports;
use App\Services\SalesReport;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * Sales of the last seven days, with the same meaning as in the reports: completed orders on the day they were completed.
 */
class SalesWeek extends Widget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.sales-week';

    public static function canView(): bool
    {
        return Reports::canAccess();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $today = CarbonImmutable::now(config('bana.timezone'));
        $report = new SalesReport($today->subDays(6)->toDateString(), $today->toDateString(), auth()->user()->restrictedBranchId());
        $days = collect($report->daily());
        $best = (int) $days->max('total');

        return [
            'total' => $report->money((int) $days->sum('total')),
            'orders' => $days->sum('orders'),
            'best' => $best,
            'days' => $days->map(fn (array $day): array => [
                'name' => CarbonImmutable::parse($day['date'])->locale('ar')->dayName,
                'amount' => $report->money($day['total']),
                'total' => $day['total'],
                // Leaves room for the day's name under the bar.
                'height' => $best > 0 ? round($day['total'] / $best * 84) : 0,
            ]),
            'reportsUrl' => Reports::getUrl(),
        ];
    }
}
