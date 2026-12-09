<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Shopping category (men, women, kids, optical, sun…), managed from the admin panel.
 */
#[Fillable(['name', 'slug', 'icon', 'sort_order', 'is_active'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * Icons the app ships (client/src/components/icons, CategoryIcon), keyed as stored in `icon`.
     * Adding a key here needs a matching icon in the app; unknown keys fall back to glasses there.
     *
     * @var array<string, string>
     */
    public const ICONS = [
        'men' => 'رجالي',
        'women' => 'نسائي',
        'kids' => 'أطفال',
        'optical' => 'نظارة طبية',
        'sun' => 'نظارة شمسية',
    ];

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    /**
     * @param  Builder<Category>  $query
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
        return ['is_active' => 'boolean'];
    }
}
