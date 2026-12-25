<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * The greeting at the top of the home, with the one thing most worth opening.
 */
class Welcome extends Widget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.welcome';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $ordersUrl = OrderResource::canAccess() ? OrderResource::getUrl('index') : null;

        return [
            'greeting' => CarbonImmutable::now(config('bana.timezone'))->hour < 12 ? 'صباح الخير' : 'مساء الخير',
            'name' => auth()->user()->name,
            'ordersUrl' => $ordersUrl,
            'pending' => $ordersUrl ? OrderResource::getEloquentQuery()->where('status', 'pending')->count() : 0,
            // Left at its local default on a server, the link would open the visitor's own computer.
            'storeUrl' => app()->isLocal() || ! str_contains((string) config('bana.web_url'), 'localhost') ? config('bana.web_url') : null,
        ];
    }
}
