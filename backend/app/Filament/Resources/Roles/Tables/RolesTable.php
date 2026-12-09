<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('الدور')->searchable(),
                TextColumn::make('permissions')
                    ->label('الصلاحيات')
                    ->state(fn (Role $record): string => $record->is_super ? 'كل الصلاحيات' : count($record->permissions ?? []).' من '.count(Role::PERMISSIONS)),
                IconColumn::make('is_branch_scoped')->label('مقيّد بفرع')->boolean(),
                TextColumn::make('users_count')->label('المستخدمون')->counts('users'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->hidden(fn (Role $record): bool => $record->is_super || $record->users()->exists()),
            ]);
    }
}
