<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\ImportsSheets;
use App\Filament\Support\ProductPhotos;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    use ImportsSheets;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->templateAction(['frames', 'contacts', 'accessories'], 'تنزيل قالب المنتجات الجديدة'),
            $this->importAction(['frames', 'contacts', 'accessories'], 'إضافة منتجات جديدة من Excel', 'يضيف منتجات غير موجودة في اللوحة، ولا يعدّل الموجود. لتعديل الكميات أو الأسعار استخدم صفحة «المخزون».'),
            $this->photosAction(),
            CreateAction::make(),
        ];
    }

    private function photosAction(): Action
    {
        return Action::make('uploadPhotos')
            ->label('رفع صور المنتجات')
            ->color('gray')
            ->modalHeading('رفع صور المنتجات')
            ->modalSubmitActionLabel('ربط الصور بالمنتجات')
            ->schema([
                FileUpload::make('photos')
                    ->label('الصور')
                    ->helperText('اسم كل صورة هو كود الصنف، مثل BN-101.png. الأفضل PNG أو WebP بخلفية شفافة، حتى 4 ميجابايت للصورة و50 صورة في المرة. الصورة الجديدة تحل محل القديمة.')
                    ->multiple()
                    ->panelLayout('grid')
                    ->storeFiles(false)
                    ->acceptedFileTypes(['image/png', 'image/webp', 'image/jpeg'])
                    ->maxSize(4096)
                    ->maxFiles(50)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $result = app(ProductPhotos::class)->attach($data['photos']);
                $unmatched = $result['unmatched'];

                Notification::make()
                    ->title('تم رفع الصور')
                    ->body("جديدة: {$result['added']} · بدل صورة قديمة: {$result['replaced']}".($unmatched === [] ? '' : '<br>لم نجد لها منتجًا، أو تكررت: '.e(collect($unmatched)->take(20)->implode('، ')).(count($unmatched) > 20 ? ' …' : '')))
                    ->status($unmatched === [] ? 'success' : 'warning')
                    ->persistent()
                    ->send();
            });
    }
}
