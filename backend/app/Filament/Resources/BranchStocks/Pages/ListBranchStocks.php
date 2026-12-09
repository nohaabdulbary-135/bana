<?php

namespace App\Filament\Resources\BranchStocks\Pages;

use App\Filament\Resources\BranchStocks\BranchStockResource;
use App\Filament\Support\CatalogSheetImporter;
use App\Models\ImportRun;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListBranchStocks extends ListRecords
{
    protected static string $resource = BranchStockResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->templateAction(),
            $this->importAction(),
            CreateAction::make(),
        ];
    }

    /**
     * Download an .xlsx pre-filled with today's values, to edit and upload back.
     */
    private function templateAction(): Action
    {
        return Action::make('downloadTemplate')
            ->visible(fn (): bool => auth()->user()?->hasPermission('imports.manage') ?? false)
            ->label('تنزيل قالب Excel')
            ->color('gray')
            ->modalWidth('md')
            ->schema([
                Select::make('type')->label('نوع القالب')->options(ImportRun::TYPES)->default('stock')->required(),
            ])
            ->action(function (array $data) {
                $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bana-template-'.Str::uuid().'.xlsx';
                app(CatalogSheetImporter::class)->writeTemplate($data['type'], $path, auth()->user());

                return response()->download($path, "bana-{$data['type']}.xlsx")->deleteFileAfterSend();
            });
    }

    /**
     * Two steps: upload the sheet, review what would change, then apply it (SRS §5).
     */
    private function importAction(): Action
    {
        return Action::make('importExcel')
            ->visible(fn (): bool => auth()->user()?->hasPermission('imports.manage') ?? false)
            ->label('استيراد من Excel')
            ->modalHeading('استيراد كميات أو أسعار')
            ->modalSubmitActionLabel('تطبيق التغييرات')
            ->modalWidth('3xl')
            ->steps([
                Step::make('الملف')
                    ->description('اختر نوع الملف وارفعه')
                    ->schema([
                        Select::make('type')
                            ->label('نوع الاستيراد')
                            ->options(ImportRun::TYPES)
                            ->default('stock')
                            ->helperText('الكميات: الأعمدة sku والفرع والكمية. الأسعار: الأعمدة sku والسعر والسعر قبل الخصم (اختياري). الأسعار بوحدات العملة الأساسية الكاملة.')
                            ->required(),
                        FileUpload::make('file')
                            ->label('ملف Excel أو CSV')
                            ->helperText('نزّل القالب أولًا للحصول على الأعمدة الصحيحة.')
                            ->storeFiles(false)
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'text/csv',
                                'text/plain',
                                'application/csv',
                            ])
                            ->maxSize(10240)
                            ->required(),
                    ]),
                Step::make('المعاينة')
                    ->description('راجع ما سيتغير قبل التطبيق')
                    ->schema([
                        Html::make(fn (Get $get): HtmlString => $this->previewHtml($get('type'), $get('file'))),
                    ]),
            ])
            ->action(function (array $data): void {
                $file = $this->uploadedFile($data['file'] ?? null);
                $importer = app(CatalogSheetImporter::class);
                $plan = $importer->analyze($data['type'], $file->getRealPath(), $file->getClientOriginalExtension(), auth()->user());

                $run = $importer->apply($plan, $file->getClientOriginalName(), auth()->user());

                Notification::make()
                    ->title('تم الاستيراد')
                    ->body("جديد: {$run->created_count} · محدّث: {$run->updated_count} · بدون تغيير: {$run->unchanged_count} · مرفوض: {$run->failed_count}")
                    ->success($run->failed_count === 0)
                    ->warning($run->failed_count > 0)
                    ->send();
            });
    }

    private function previewHtml(?string $type, mixed $upload): HtmlString
    {
        $file = $this->uploadedFile($upload);

        if ($file === null || $type === null) {
            return new HtmlString('<p>ارفع ملفًا في الخطوة السابقة.</p>');
        }

        $plan = app(CatalogSheetImporter::class)->analyze($type, $file->getRealPath(), $file->getClientOriginalExtension(), auth()->user());
        $actions = ['create' => 'جديد', 'update' => 'تحديث', 'unchanged' => 'بدون تغيير'];

        $html = "<p><strong>جديد:</strong> {$plan['created']} &nbsp; <strong>تحديث:</strong> {$plan['updated']} &nbsp; <strong>بدون تغيير:</strong> {$plan['unchanged']} &nbsp; <strong>مرفوض:</strong> ".count($plan['failures']).'</p>';

        $changes = collect($plan['changes'])->where('action', '!=', 'unchanged');

        if ($changes->isNotEmpty()) {
            $html .= '<table style="width:100%;margin-top:.75rem;text-align:start"><tr><th>الصف</th><th>الصنف</th><th>الإجراء</th><th>من</th><th>إلى</th></tr>';

            foreach ($changes->take(50) as $change) {
                $html .= '<tr><td>'.$change['row'].'</td><td>'.e($change['label']).'</td><td>'.$actions[$change['action']].'</td><td>'.e((string) ($change['from'] ?? '—')).'</td><td>'.e((string) $change['to']).'</td></tr>';
            }

            $html .= '</table>';

            if ($changes->count() > 50) {
                $html .= '<p>… و'.($changes->count() - 50).' تغييرًا آخر.</p>';
            }
        }

        if ($plan['failures'] !== []) {
            $html .= '<p style="margin-top:.75rem"><strong>صفوف سترفض (تُصلح في الملف وتُرفع مجددًا):</strong></p><ul>';

            foreach (array_slice($plan['failures'], 0, 30) as $failure) {
                $html .= '<li>صف '.$failure['row'].': '.e($failure['reason']).'</li>';
            }

            $html .= '</ul>';
        }

        return new HtmlString($html);
    }

    /**
     * The uploaded file as Filament hands it over (single value or a keyed array of uploads).
     */
    private function uploadedFile(mixed $upload): TemporaryUploadedFile|UploadedFile|null
    {
        $file = is_array($upload) ? Arr::first($upload) : $upload;

        return $file instanceof TemporaryUploadedFile || $file instanceof UploadedFile ? $file : null;
    }
}
