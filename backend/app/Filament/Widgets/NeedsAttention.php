<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Prescriptions\PrescriptionResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\ProductVariant;
use Filament\Widgets\Widget;

/**
 * What waits for this staff member, each card opening its page with only those rows. Counts follow the pages' own
 * rules, so a technician counts their own chats and a branch its own orders.
 */
class NeedsAttention extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.needs-attention';

    public static function canView(): bool
    {
        return OrderResource::canAccess() || PrescriptionResource::canAccess() || ConversationResource::canAccess() || ProductResource::canAccess();
    }

    /**
     * @return array{cards: list<array{label: string, count: int, icon: string, url: string, warn: bool}>}
     */
    protected function getViewData(): array
    {
        $cards = [];

        if (OrderResource::canAccess()) {
            $cards[] = $this->card('طلبات بانتظار التأكيد', OrderResource::getEloquentQuery()->where('status', 'pending')->count(), 'heroicon-o-shopping-bag',
                OrderResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending']]]));
        }
        if (PrescriptionResource::canAccess()) {
            $cards[] = $this->card('وصفات للمراجعة', PrescriptionResource::getEloquentQuery()->where('status', 'pending')->count(), 'heroicon-o-document-text',
                PrescriptionResource::getUrl('index', ['filters' => ['status' => ['value' => 'pending']]]));
        }
        if (ConversationResource::canAccess()) {
            $cards[] = $this->card('محادثات فيها رسائل جديدة', ConversationResource::getEloquentQuery()->unread()->count(), 'heroicon-o-chat-bubble-left-right',
                ConversationResource::getUrl('index', ['filters' => ['unread' => ['isActive' => true]]]));
        }
        if (ProductResource::canAccess()) {
            $count = ProductVariant::query()->soldOut()->count();
            $cards[] = $this->card('ألوان نفدت من كل الفروع', $count, 'heroicon-o-archive-box',
                ProductResource::getUrl('index', ['filters' => ['sold_out' => ['isActive' => true]]]), warn: $count > 0);
        }

        return ['cards' => $cards];
    }

    /**
     * @return array{label: string, count: int, icon: string, url: string, warn: bool}
     */
    private function card(string $label, int $count, string $icon, string $url, bool $warn = false): array
    {
        return ['label' => $label, 'count' => $count, 'icon' => $icon, 'url' => $url, 'warn' => $warn];
    }
}
