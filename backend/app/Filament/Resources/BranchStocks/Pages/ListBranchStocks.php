<?php

namespace App\Filament\Resources\BranchStocks\Pages;

use App\Filament\Resources\BranchStocks\BranchStockResource;
use App\Filament\Support\ImportsSheets;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBranchStocks extends ListRecords
{
    use ImportsSheets;

    protected static string $resource = BranchStockResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->templateAction(['stock', 'prices'], 'تنزيل الكميات أو الأسعار الحالية'),
            $this->importAction(['stock', 'prices'], 'تعديل الكميات أو الأسعار من Excel', 'يعدّل منتجات موجودة في اللوحة فقط، ولا يضيف منتجات. لإضافة منتجات جديدة استخدم صفحة «المنتجات».'),
            CreateAction::make(),
        ];
    }
}
