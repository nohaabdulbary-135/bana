<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Support\RequiresPermission;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * About us, privacy, terms and returns. Only the text is edited here; the pages themselves are fixed.
 */
class PageResource extends Resource
{
    use RequiresPermission;

    protected static ?string $model = Page::class;

    protected static string $permission = 'settings.manage';

    protected static ?string $modelLabel = 'صفحة';

    protected static ?string $pluralModelLabel = 'الصفحات والسياسات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static string|UnitEnum|null $navigationGroup = 'الإعدادات';

    protected static ?int $navigationSort = 9;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('title')->label('العنوان')->required()->maxLength(120),
                Textarea::make('body')
                    ->label('النص')
                    ->helperText('اترك سطرًا فارغًا بين الفقرات. السطر الذي يبدأ بـ «# » يظهر عنوانًا فرعيًا. بدون نص تظهر الصفحة «قريبًا».')
                    ->rows(24)
                    ->maxLength(60000),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('الصفحة'),
                TextColumn::make('body')->label('الحالة')->formatStateUsing(fn (?string $state): string => filled($state) ? 'منشورة' : 'فارغة')->badge()->default('فارغة')
                    ->color(fn (?string $state): string => filled($state) ? 'success' : 'warning'),
                TextColumn::make('updated_at')->label('آخر تعديل')->since(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('open')->label('الرابط العام')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Page $record): string => route('pages.show', $record->key))->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
