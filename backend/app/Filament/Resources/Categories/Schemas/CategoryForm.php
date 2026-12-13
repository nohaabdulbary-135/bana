<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Support\SlugField;
use App\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الفئة')
                    ->columns(2)
                    ->schema([
                        SlugField::source('name')->label('الاسم')->required()->maxLength(255),
                        SlugField::slug(),
                        Select::make('kind')
                            ->label('تصنيفها')
                            ->helperText('في التطبيق يختار العميل «لمن النظارة» أولًا ثم «نوع النظارة»، وأنواع العدسات اللاصقة والمحاليل تظهر في أقسامها.')
                            ->options(Category::KINDS)
                            ->default('audience')
                            ->selectablePlaceholder(false)
                            ->required(),
                        Select::make('icon')
                            ->label('الأيقونة')
                            ->helperText('من أيقونات التطبيق. بدون اختيار تظهر أيقونة نظارة.')
                            ->options(Category::ICONS)
                            ->in(array_keys(Category::ICONS)),
                        TextInput::make('sort_order')
                            ->label('الترتيب')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('مفعّلة')
                            ->default(true),
                    ]),
            ]);
    }
}
