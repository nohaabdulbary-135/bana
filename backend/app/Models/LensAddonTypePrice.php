<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * What a lens origin costs on one lens type, instead of the addon's own price.
 */
#[Fillable(['lens_addon_id', 'lens_type_id', 'price'])]
class LensAddonTypePrice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['lens_type_id' => 'integer', 'price' => 'integer'];
    }
}
