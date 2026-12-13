<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['role', 'branch']))
            ->columns([
                TextColumn::make('name')->label('الاسم')->description(fn (User $record): string => $record->email)->searchable(['name', 'email']),
                TextColumn::make('role.name')->label('الدور')->badge(),
                TextColumn::make('branch.name')->label('الفرع')->placeholder('—'),
                IconColumn::make('is_active')->label('مفعّل')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (User $record): bool => UserResource::canEdit($record)),
                DeleteAction::make()->hidden(fn (User $record): bool => $record->is(auth()->user()) || ! UserResource::canDelete($record)),
            ]);
    }
}
