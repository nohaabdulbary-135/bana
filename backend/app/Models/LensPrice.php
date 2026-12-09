<?php

namespace App\Models;

use Database\Factories\LensPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One price band of a lens type, on absolute SPH/CYL power. A null bound is open.
 */
#[Fillable(['lens_type_id', 'sph_min', 'sph_max', 'cyl_min', 'cyl_max', 'price'])]
class LensPrice extends Model
{
    /** @use HasFactory<LensPriceFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<LensType, $this>
     */
    public function lensType(): BelongsTo
    {
        return $this->belongsTo(LensType::class);
    }

    /**
     * Whether this band covers the given absolute powers (bounds inclusive).
     */
    public function matches(float $sph, float $cyl): bool
    {
        return self::within($sph, $this->sph_min, $this->sph_max)
            && self::within($cyl, $this->cyl_min, $this->cyl_max);
    }

    private static function within(float $value, ?string $min, ?string $max): bool
    {
        return ($min === null || $value >= (float) $min) && ($max === null || $value <= (float) $max);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sph_min' => 'decimal:2',
            'sph_max' => 'decimal:2',
            'cyl_min' => 'decimal:2',
            'cyl_max' => 'decimal:2',
            'price' => 'integer',
        ];
    }
}
