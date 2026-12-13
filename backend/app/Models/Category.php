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
#[Fillable(['name', 'slug', 'kind', 'icon', 'sort_order', 'is_active'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * How the app uses the category: the audience is picked first, the glasses type after it.
     *
     * @var array<string, string>
     */
    public const KINDS = [
        'audience' => 'لمن النظارة (تظهر أولًا)',
        'type' => 'نوع النظارة (تظهر بعدها)',
        'contact' => 'نوع العدسات اللاصقة',
        'accessory' => 'نوع المحاليل والملحقات',
    ];

    /**
     * Mirrors the column default.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['kind' => 'audience'];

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
        'lens-clear' => 'عدسة طبية شفافة',
        'lens-color' => 'عدسة طبية ملونة',
        'lens-cosmetic' => 'عدسة تجميلية',
        'solution' => 'محلول',
        'case' => 'علبة وملحقات',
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
