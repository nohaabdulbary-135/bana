<?php

namespace App\Filament\Resources\Conversations;

use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Filament\Resources\Conversations\Pages\ViewConversation;
use App\Models\Conversation;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Customer chats. A doctor sees only the threads assigned to them; technicians see all (SRS §4).
 * The list never shows message text; opening a thread is audited.
 */
class ConversationResource extends Resource
{
    protected static ?string $model = Conversation::class;

    protected static ?string $modelLabel = 'محادثة';

    protected static ?string $pluralModelLabel = 'المحادثات';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->hasPermission('chat.reply') || $user->hasPermission('chat.reply_all'));
    }

    /**
     * @return Builder<Conversation>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->when(! $user?->hasPermission('chat.reply_all'), fn (Builder $query) => $query->where('assigned_to', $user?->id));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'assignee'])->withCount(['messages as unread_count' => fn ($q) => $q->where('sender', 'customer')->whereNull('read_at')]))
            ->columns([
                TextColumn::make('customer.name')->label('العميل')->placeholder('-')->searchable(),
                TextColumn::make('customer.phone')->label('الجوال')->searchable(),
                TextColumn::make('topic')->label('موجّهة إلى')->badge()->formatStateUsing(fn (string $state): string => Conversation::TOPICS[$state] ?? $state),
                TextColumn::make('unread_count')->label('غير مقروءة')->badge()->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('assignee.name')->label('المسندة إلى')->placeholder('غير مسندة'),
                TextColumn::make('last_message_at')->label('آخر رسالة')->since()->sortable(),
            ])
            ->filters([Filter::make('unread')->label('فيها رسائل جديدة')->toggle()->query(fn (Builder $query) => $query->unread())])
            ->recordActions([ViewAction::make()->label('فتح')]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConversations::route('/'),
            'view' => ViewConversation::route('/{record}'),
        ];
    }
}
