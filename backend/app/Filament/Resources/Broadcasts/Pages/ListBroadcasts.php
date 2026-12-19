<?php

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Models\Broadcast;
use App\Models\Customer;
use App\Services\BroadcastSender;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListBroadcasts extends ListRecords
{
    protected static string $resource = BroadcastResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('send')
                ->label('إرسال إشعار')
                ->modalHeading('إشعار جديد للعملاء')
                ->modalDescription(function (): string {
                    $customers = Customer::query()->whereNull('deleted_at');

                    return 'يصل صندوق الإشعارات لدى '.(clone $customers)->count().' عميل، ويظهر على جوال من طلب العروض منهم ('
                        .$customers->where('offers_opt_in', true)->count().'). لا يمكن التراجع بعد الإرسال.';
                })
                ->schema([
                    TextInput::make('title')->label('العنوان')->required()->maxLength(60)->placeholder('مثل: خصومات العيد'),
                    TextInput::make('body')->label('النص')->required()->maxLength(180)->placeholder('مثل: خصم 20% على كل الإطارات حتى الخميس.'),
                    Toggle::make('opens_sale')->label('الضغط عليه يفتح المنتجات المخفضة')->default(true),
                ])
                ->modalSubmitActionLabel('إرسال')
                ->action(function (array $data): void {
                    $broadcast = Broadcast::create([...$data, 'user_id' => auth()->id()]);
                    app(BroadcastSender::class)->send($broadcast);

                    Notification::make()->success()->title('أُرسل الإشعار')->send();
                }),
        ];
    }
}
