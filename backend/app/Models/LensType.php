<?php

namespace App\Models;

use Database\Factories\LensTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lens kind the customer picks after the frame (single vision, progressive…), priced by prescription power.
 */
#[Fillable(['name', 'slug', 'description', 'requires_prescription', 'icon', 'sort_order', 'is_active'])]
class LensType extends Model
{
    /** @use HasFactory<LensTypeFactory> */
    use HasFactory;

    /**
     * Icons the app ships for lens types, keyed as stored in `icon`.
     *
     * @var array<string, string>
     */
    public const ICONS = [
        'none' => 'بدون مقاس',
        'single' => 'أحادي البؤرة',
        'progressive' => 'متعدد البؤر',
        'reading' => 'قراءة',
        'blue' => 'حماية من الشاشات',
    ];

    /**
     * @return HasMany<LensPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(LensPrice::class);
    }

    /**
     * @param  Builder<LensType>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The cheapest price row, shown as "from".
     */
    public function priceFrom(): ?int
    {
        return $this->prices->min('price');
    }

    /**
     * Price for one power (absolute values are used). Both powers null ⇒ the "from" price.
     * Overlapping rows resolve to the highest matching price; no matching row ⇒ null.
     */
    public function priceFor(?float $sph, ?float $cyl): ?int
    {
        if ($sph === null && $cyl === null) {
            return $this->priceFrom();
        }

        $sph = abs($sph ?? 0);
        $cyl = abs($cyl ?? 0);

        return $this->prices->filter(fn (LensPrice $row): bool => $row->matches($sph, $cyl))->max('price');
    }

    /**
     * Price for a full prescription, using the worse eye (max |SPH| and max |CYL| across both eyes).
     *
     * @param  array{right?: array{sph?: float|int|string|null, cyl?: float|int|string|null}, left?: array{sph?: float|int|string|null, cyl?: float|int|string|null}}|null  $prescription
     */
    public function priceForPrescription(?array $prescription): ?int
    {
        if ($prescription === null) {
            return $this->priceFor(null, null);
        }

        [$sph, $cyl] = self::worseEye($prescription);

        return $this->priceFor($sph, $cyl);
    }

    /**
     * @param  array{right?: array{sph?: float|int|string|null, cyl?: float|int|string|null}, left?: array{sph?: float|int|string|null, cyl?: float|int|string|null}}  $prescription
     * @return array{float, float}
     */
    public static function worseEye(array $prescription): array
    {
        $eyes = collect([$prescription['right'] ?? [], $prescription['left'] ?? []]);

        return [
            (float) $eyes->max(fn (array $eye): float => abs((float) ($eye['sph'] ?? 0))),
            (float) $eyes->max(fn (array $eye): float => abs((float) ($eye['cyl'] ?? 0))),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_prescription' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
