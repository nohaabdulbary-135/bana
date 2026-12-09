<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Models\Role;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الدور')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('اسم الدور')->required()->maxLength(255),
                        TextInput::make('key')
                            ->label('المعرّف')
                            ->helperText('حروف إنجليزية صغيرة وشرطة سفلية، مثل: sales_staff. لا يتغير بعد الإنشاء.')
                            ->required()
                            ->maxLength(255)
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->disabledOn('edit')
                            ->dehydrateStateUsing(fn (string $state): string => Str::lower($state)),
                        Toggle::make('is_branch_scoped')
                            ->label('مقيّد بفرع واحد')
                            ->helperText('صاحب هذا الدور يرى بيانات الفرع المحدد في حسابه فقط.')
                            ->disabled(fn (?Role $record): bool => (bool) $record?->is_super),
                    ]),
                Section::make('الصلاحيات')
                    ->description('المدير العام يملك كل الصلاحيات دائمًا ولا تُعدَّل.')
                    ->schema([
                        CheckboxList::make('permissions')
                            ->hiddenLabel()
                            ->options(Role::PERMISSIONS)
                            ->disabled(fn (?Role $record): bool => (bool) $record?->is_super)
                            ->columns(1),
                    ]),
            ]);
    }
}
