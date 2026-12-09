<?php

namespace App\Filament\Widgets;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dashboard home: the numbers a store owner checks first. Shown to staff who manage the catalog.
 */
class CatalogOverview extends StatsOverviewWidget
{
    protected ?string $heading = 'نظرة عامة';

    // The home page is mostly this widget; render it with the page instead of after a second request.
    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return auth()->user()?->hasPermission('catalog.manage') ?? false;
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        // Active colors that no active branch holds any unit of (includes colors whose stock was never entered).
        $withoutStock = ProductVariant::query()
            ->where('is_active', true)
            ->whereDoesntHave('stocks', fn (Builder $stock) => $stock->where('quantity', '>', 0)->whereHas('branch', fn (Builder $branch) => $branch->active()))
            ->count();

        return [
            Stat::make('المنتجات المفعّلة', Product::where('is_active', true)->count()),
            Stat::make('الماركات المفعّلة', Brand::where('is_active', true)->count()),
            Stat::make('الفروع المفعّلة', Branch::where('is_active', true)->count()),
            Stat::make('ألوان بلا كمية', $withoutStock)
                ->description('لا يحمل أي فرع منها وحدة')
                ->color($withoutStock > 0 ? 'warning' : 'success'),
        ];
    }
}
