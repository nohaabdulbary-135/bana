<?php

namespace App\Models;

use Database\Factories\LensAddonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A lens extra (coating, thickness, tint) added on top of the lens type price.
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
