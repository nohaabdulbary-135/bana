<?php

namespace App\Models;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A store branch, managed from the admin panel (pickup point, stock location).
 */
#[Fillable(['name', 'city', 'address', 'phone', 'working_hours', 'allows_pickup', 'sort_order', 'is_active'])]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /**
     * @return HasMany<BranchStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(BranchStock::class);
    }

    /**
     * Stock rows, orders and stock holds all restrict deleting the branch; such a branch can only be deactivated.
     */
    public function isInUse(): bool
    {
        return $this->stocks()->exists()
            || Order::query()->where('branch_id', $this->getKey())->exists()
            || StockHold::query()->where('branch_id', $this->getKey())->exists()
            // Deleting it would leave its staff without a branch, which lifts their branch restriction.
            || User::query()->where('branch_id', $this->getKey())->exists();
    }

    /**
     * @param  Builder<Branch>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['allows_pickup' => 'boolean', 'is_active' => 'boolean'];
    }
}
