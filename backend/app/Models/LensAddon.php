<?php

namespace App\Models;

use Database\Factories\LensAddonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lens choice (origin of manufacture, coating, thickness, tint) added on top of the lens type price.
 */
#[Fillable(['name', 'slug', 'description', 'group', 'price', 'sort_order', 'is_active'])]
class LensAddon extends Model
{
    /** @use HasFactory<LensAddonFactory> */
    use HasFactory;

    /**
     * Addon groups, keyed as stored in `group`. The app renders them in this order.
     *
     * @var array<string, string>
     */
    public const GROUPS = [
        'origin' => 'صناعة العدسة',
        'coating' => 'طبقات الحماية',
        'thickness' => 'سماكة العدسة',
        'tint' => 'لون العدسة',
    ];

    /**
     * Groups where several addons can be picked together; every other group is pick-one.
     *
     * @var list<string>
     */
    public const MULTIPLE_GROUPS = ['coating'];

    /**
     * Groups the customer must pick from once staff have added an active choice to them.
     *
     * @var list<string>
     */
    public const REQUIRED_GROUPS = ['origin'];

    /** The group whose price can differ per lens type. */
    public const PER_TYPE_GROUP = 'origin';

    /**
     * @return HasMany<LensAddonTypePrice, $this>
     */
    public function typePrices(): HasMany
    {
        return $this->hasMany(LensAddonTypePrice::class);
    }

    /**
     * Prices that replace `price` on particular lens types, keyed by lens type id.
     *
     * @return array<int, int>
     */
    public function pricesByType(): array
    {
        return $this->group === self::PER_TYPE_GROUP ? $this->typePrices->pluck('price', 'lens_type_id')->all() : [];
    }

    public function priceFor(int $lensTypeId): int
    {
        return $this->pricesByType()[$lensTypeId] ?? $this->price;
    }

    /**
     * @param  Builder<LensAddon>  $query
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
        return [
            'price' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
