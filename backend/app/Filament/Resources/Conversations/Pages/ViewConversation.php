<?php

namespace App\Filament\Resources\Conversations\Pages;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Models\AuditLog;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\ChatReplyNotification;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewConversation extends ViewRecord
{
    protected static string $resource = ConversationResource::class;

    /**
     * Opening a thread is an access to possibly medical data: audited, and it marks the customer's messages read.
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        abort_unless(auth()->user()->canAccessConversation($this->getRecord()), 403);

        AuditLog::record('conversation.viewed', $this->getRecord());
        $this->getRecord()->messages()->where('sender', 'customer')->whereNull('read_at')->update(['read_at' => now()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')
                ->label('رد')
                ->color('primary')
                ->schema([
                    Textarea::make('body')->label('الرسالة')->maxLength(Message::MAX_BODY)->rows(4),
                    FileUpload::make('image')->label('صورة (اختياري)')->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(5120)->disk('local')->directory('chat')->visibility('private'),
                ])
                ->action(function (array $data): void {
                    if (blank($data['body'] ?? null) && blank($data['image'] ?? null)) {
                        Notification::make()->title('اكتب رسالة أو أرفق صورة.')->danger()->send();

                        return;
                    }
                    $this->reply($data['body'] ?? null, $data['image'] ?? null);
                }),
            Action::make('assign')
                ->label('إسناد')
                ->visible(fn (): bool => auth()->user()->hasPermission('chat.reply_all'))
                ->schema([
                    Select::make('user_id')->label('المسؤول')->required()->options(fn (): array => User::query()->with('role')->get()
                        ->filter(fn (User $user): bool => $user->is_active && ($user->hasPermission('chat.reply') || $user->hasPermission('chat.reply_all')))
                        ->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data): void {
                    $this->getRecord()->update(['assigned_to' => $data['user_id']]);
                    AuditLog::record('conversation.assigned', $this->getRecord(), meta: ['assigned_to' => (int) $data['user_id']]);
                    Notification::make()->title('تم الإسناد.')->success()->send();
                }),
        ];
    }

    private function reply(?string $body, ?string $image): void
    {
        /** @var Conversation $conversation */
        $conversation = $this->getRecord();
        abort_unless(auth()->user()->canAccessConversation($conversation), 403);

        $conversation->messages()->create(['sender' => 'staff', 'user_id' => auth()->id(), 'body' => filled($body) ? trim($body) : null, 'image_path' => $image]);
        $conversation->update(['last_message_at' => now()]);

        // One alert is enough until the customer reads it, so a burst of replies does not flood their inbox.
        // Counted per thread, so a waiting reply from one person does not hide a new reply from another.
        $alreadyWaiting = $conversation->customer->unreadNotifications()->where('type', ChatReplyNotification::class)->where('data->data->topic', $conversation->topic)->where('data->data->staff', $conversation->staff_id)->exists();
        if (! $alreadyWaiting) {
            $conversation->customer->notify(new ChatReplyNotification($conversation->topic, $conversation->staff_id));
        }

        Notification::make()->title('تم إرسال الرد.')->success()->send();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('المحادثة')->columns(3)->schema([
                TextEntry::make('customer.name')->label('العميل')->placeholder('-'),
                TextEntry::make('customer.phone')->label('الجوال'),
                TextEntry::make('assignee.name')->label('المسندة إلى')->placeholder('غير مسندة'),
                TextEntry::make('topic')->label('موجّهة إلى')->formatStateUsing(fn (string $state): string => Conversation::TOPICS[$state] ?? $state),
            ]),
            Section::make('الرسائل')->description('الأحدث في الأسفل. أعد تحميل الصفحة لرؤية رسائل جديدة.')->schema([
                RepeatableEntry::make('messages')->hiddenLabel()->placeholder('لا رسائل بعد')->columns(4)->schema([
                    TextEntry::make('sender')->label('المرسل')->formatStateUsing(fn (string $state, Message $record): string => $state === 'customer' ? 'العميل' : ($record->author?->name ?? 'الفريق')),
                    TextEntry::make('body')->label('الرسالة')->placeholder('-')->columnSpan(2),
                    TextEntry::make('image_path')->label('الصورة')->placeholder('-')->formatStateUsing(fn (): string => 'فتح الصورة')
                        ->url(fn (Message $record): ?string => $record->image_path ? route('chat.image', $record) : null, shouldOpenInNewTab: true),
                ]),
            ]),
        ]);
    }
}
