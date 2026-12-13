<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Staff account for the admin panel (doctors, technicians, branch staff, admins).
 * Customers are a separate model (SRS §9).
 */
#[Fillable(['name', 'email', 'phone', 'password', 'role_id', 'branch_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * New accounts start active (mirrors the column default, so it also holds before the first reload).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * Only active staff who hold a role may open the panel; what they see depends on the role's permissions.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->role !== null;
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && $this->role?->grants($permission) === true;
    }

    /**
     * The only branch this user may work with, or null when not restricted to one (SRS §4 fixed rule).
     */
    public function restrictedBranchId(): ?int
    {
        return $this->role?->is_branch_scoped ? $this->branch_id : null;
    }

    /**
     * Prescriptions this user may open: all for reviewers of everything, else only the ones assigned to them.
     */
    public function canReviewPrescription(Prescription $prescription): bool
    {
        return $this->hasPermission('prescriptions.review_all')
            || ($this->hasPermission('prescriptions.review') && $prescription->assigned_to === $this->id);
    }

    /**
     * Active doctors or technicians a customer may choose for this topic: only those who can actually answer.
     *
     * @return Collection<int, User>
     */
    public static function chatStaff(string $topic): Collection
    {
        return static::query()->where('is_active', true)
            ->whereHas('role', fn (Builder $role) => $role->where('key', Conversation::TOPIC_ROLES[$topic]))
            ->with(['role', 'branch'])->orderBy('name')->get()
            ->filter(fn (User $user): bool => $user->hasPermission('chat.reply') || $user->hasPermission('chat.reply_all'))
            ->values();
    }

    /**
     * Conversations this user may open: all for chat managers, else only the ones assigned to them.
     */
    public function canAccessConversation(Conversation $conversation): bool
    {
        return $this->hasPermission('chat.reply_all')
            || ($this->hasPermission('chat.reply') && $conversation->assigned_to === $this->id);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
