<?php

namespace App\Filament\Resources\Brands\Schemas;

use App\Filament\Support\SlugField;
use App\Services\LightImages;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الماركة')
                    ->columns(2)
                    ->schema([
                        SlugField::source('name')->label('الاسم')->required()->maxLength(255),
                        SlugField::slug(),
                        TextInput::make('tagline')
                            ->label('الوصف القصير')
                            ->helperText('يظهر تحت اسم الماركة في التطبيق، مثل: نسائية، عصرية.')
                            ->maxLength(255),
                        TextInput::make('sort_order')
                            ->label('الترتيب')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        FileUpload::make('logo_path')
                            ->label('الشعار')
                            ->helperText('PNG أو WebP بخلفية شفافة. بدون شعار يظهر الاسم نصًا.')
                            ->disk('public')
                            ->directory('brands')
                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => LightImages::store($file, 'brands'))
                            ->acceptedFileTypes(['image/png', 'image/webp', 'image/jpeg'])
                            ->maxSize(2048)
                            ->columnSpanFull(),
                        Toggle::make('is_active')
                            ->label('مفعّلة')
                            ->default(true),
                    ]),
            ]);
    }
}
