<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Banners\BannerResource;
use App\Filament\Resources\BranchStocks\BranchStockResource;
use App\Filament\Resources\Discounts\DiscountResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use Filament\Widgets\Widget;

/**
 * Shortcuts to the pages used most, and the size of the store in one line.
 */
class QuickLinks extends Widget
{
    protected static ?int $sort = 6;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.quick-links';

    public static function canView(): bool
    {
        return self::links() !== [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'links' => self::links(),
            'store' => ProductResource::canAccess() ? [
                'المنتجات المفعّلة' => Product::where('is_active', true)->count(),
                'الماركات المفعّلة' => Brand::where('is_active', true)->count(),
                'الفروع المفعّلة' => Branch::where('is_active', true)->count(),
            ] : [],
        ];
    }

    /**
     * @return list<array{string, string, string}>
     */
    private static function links(): array
    {
        return array_values(array_filter([
            ProductResource::canAccess() ? ['إضافة منتج', 'heroicon-o-plus', ProductResource::getUrl('create')] : null,
            BannerResource::canAccess() ? ['إضافة عرض', 'heroicon-o-photo', BannerResource::getUrl('create')] : null,
            BranchStockResource::canAccess() ? ['تعديل المخزون', 'heroicon-o-archive-box', BranchStockResource::getUrl('index')] : null,
            DiscountResource::canAccess() ? ['التخفيضات', 'heroicon-o-receipt-percent', DiscountResource::getUrl('index')] : null,
        ]));
    }
}
