<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\OrdersExporter;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->exportAction()];
    }

    /**
     * Excel for the accounting system (SRS §5). Uses the resource query, so branch staff only export their own branch.
     */
    private function exportAction(): Action
    {
        return Action::make('exportExcel')
            ->label('تصدير Excel')
            ->color('gray')
            ->modalHeading('تصدير الطلبات للنظام المحاسبي')
            ->modalSubmitActionLabel('تنزيل')
            ->modalWidth('md')
            ->schema([
                DatePicker::make('from')->label('من تاريخ')->default(now()->startOfMonth())->required(),
                DatePicker::make('to')->label('إلى تاريخ')->default(now())->required()->afterOrEqual('from'),
                Select::make('statuses')->label('الحالات')->multiple()->options(Order::STATUSES)->default(['completed'])->helperText('اتركها فارغة لكل الحالات.'),
            ])
            ->action(function (array $data) {
                $query = OrderResource::getEloquentQuery()
                    ->whereDate('created_at', '>=', $data['from'])
                    ->whereDate('created_at', '<=', $data['to'])
                    ->when($data['statuses'] ?? [], fn ($q, array $statuses) => $q->whereIn('status', $statuses));

                $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bana-orders-'.Str::uuid().'.xlsx';
                $rows = app(OrdersExporter::class)->write($query, $path);

                if ($rows === 0) {
                    @unlink($path);
                    Notification::make()->title('لا توجد طلبات في هذه الفترة.')->warning()->send();

                    return null;
                }

                return response()->download($path, "bana-orders-{$data['from']}-{$data['to']}.xlsx")->deleteFileAfterSend();
            });
    }
}
