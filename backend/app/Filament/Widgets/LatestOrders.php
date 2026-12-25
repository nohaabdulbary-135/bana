<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Widgets\Widget;

class LatestOrders extends Widget
{
    protected static ?int $sort = 5;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.latest-orders';

    public static function canView(): bool
    {
        return OrderResource::canAccess();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'orders' => OrderResource::getEloquentQuery()->with(['customer', 'branch'])->latest('id')->limit(5)->get(),
            'allUrl' => OrderResource::getUrl('index'),
        ];
    }
}
