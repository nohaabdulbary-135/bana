<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Reports;
use App\Services\SalesReport;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * The products sold most in the last 30 days, all their colors together.
 */
class TopSellers extends Widget
{
    protected static ?int $sort = 4;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.top-sellers';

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

        return ['products' => (new SalesReport($today->subDays(29)->toDateString(), $today->toDateString(), auth()->user()->restrictedBranchId()))->topProducts(4)];
    }
}
