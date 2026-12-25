<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A home offer; all the live ones take turns at the top of the home. Staff choose its text, image, button and where a tap leads, with optional dates.
 */
#[Fillable(['eyebrow', 'title', 'button_label', 'image_path', 'target_type', 'target_value', 'is_active', 'starts_at', 'ends_at', 'sort_order'])]
class Banner extends Model
{
    public const TARGETS = [
        'sale' => 'المنتجات التي عليها خصم',
        'category' => 'فئة',
        'brand' => 'ماركة',
        'product' => 'منتج',
        'store' => 'المتجر كله',
        'none' => 'بلا وجهة (للعرض فقط)',
    ];

    /**
     * Active and inside its dates now.
     *
     * @param  Builder<Banner>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')->orderByDesc('id');
    }

    /** Why a customer does or does not see it now, for the dashboard. */
    public function status(): string
    {
        return match (true) {
            ! $this->is_active => 'متوقف',
            $this->starts_at?->isFuture() ?? false => 'مجدول',
            $this->ends_at?->isPast() ?? false => 'منتهٍ',
            default => 'يظهر الآن',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
