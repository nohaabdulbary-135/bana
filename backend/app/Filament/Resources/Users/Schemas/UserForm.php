<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات المستخدم')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('الاسم')->required()->maxLength(255),
                        TextInput::make('email')->label('البريد الإلكتروني')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                        TextInput::make('phone')
                            ->label('رقم الواتساب')
                            ->tel()
                            ->maxLength(20)
                            ->helperText('اختياري، لتنبيهات الطلبات. مثال: 05xxxxxxxx')
                            ->rules([
                                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    if (filled($value) && Customer::normalizePhone((string) $value) === null) {
                                        $fail('رقم غير صحيح.');
                                    }
                                },
                            ])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Customer::normalizePhone($state) : null),
                        TextInput::make('password')
                            ->label('كلمة المرور')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn (?User $record): bool => $record === null)
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (?User $record): ?string => $record ? 'اتركها فارغة للإبقاء على الحالية.' : null),
                        Select::make('role_id')
                            ->label('الدور')
                            // Only a super user may hand out (or keep editing an account with) the all-permissions role.
                            ->relationship('role', 'name', fn (Builder $query): Builder => self::actorIsSuper() ? $query : $query->where('is_super', false))
                            ->rules([
                                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    if (Role::find($value)?->is_super && ! self::actorIsSuper()) {
                                        $fail('لا يمكنك منح هذا الدور.');
                                    }
                                },
                            ])
                            ->preload()
                            ->required()
                            ->live(),
                        Select::make('branch_id')
                            ->label('الفرع')
                            ->relationship('branch', 'name')
                            ->preload()
                            ->helperText(fn (Get $get): string => Role::find($get('role_id'))?->is_branch_scoped
                                ? 'يرى هذا المستخدم بيانات هذا الفرع فقط.'
                                : 'يظهر للعميل بجانب الاسم عند اختيار من يحادثه.')
                            ->visible(fn (Get $get): bool => self::usesBranch(Role::find($get('role_id'))))
                            ->required(fn (Get $get): bool => (bool) Role::find($get('role_id'))?->is_branch_scoped),
                        Toggle::make('is_active')
                            ->label('مفعّل')
                            ->helperText('الحساب غير المفعّل لا يستطيع دخول اللوحة.')
                            ->default(true)
                            ->disabled(fn (?User $record): bool => $record?->is(auth()->user()) ?? false),
                    ]),
            ]);
    }

    /** Branch-limited roles, plus doctors and technicians whose branch customers see in the app. */
    private static function usesBranch(?Role $role): bool
    {
        return $role !== null && ($role->is_branch_scoped || in_array($role->key, Conversation::TOPIC_ROLES, true));
    }

    private static function actorIsSuper(): bool
    {
        /** @var User|null $actor */
        $actor = auth()->user();

        return (bool) $actor?->role?->is_super;
    }
}
