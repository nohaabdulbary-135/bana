<?php

namespace App\Filament\Support;

use App\Models\ProductVariant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Puts many photos on their colors at once: a photo named after a SKU (BN-101.png) belongs to that SKU.
 */
class ProductPhotos
{
    /**
     * @param  array<array-key, UploadedFile>  $files
     * @return array{added: int, replaced: int, unmatched: list<string>}
     */
    public function attach(array $files): array
    {
        $result = ['added' => 0, 'replaced' => 0, 'unmatched' => []];
        // Two SKUs that look the same as a file name would be a guess, so neither is matched.
        $variants = ProductVariant::query()->get()->groupBy(fn (ProductVariant $variant): string => $this->key($variant->sku))
            ->filter(fn ($group): bool => $group->count() === 1)->map->first();
        $done = [];

        foreach ($files as $file) {
            $filename = $file->getClientOriginalName();
            $variant = $variants[$this->key(pathinfo($filename, PATHINFO_FILENAME))] ?? null;

            if ($variant === null || isset($done[$variant->id])) {
                $result['unmatched'][] = $filename;

                continue;
            }

            $done[$variant->id] = true;
            $old = $variant->image_path;
            $variant->update(['image_path' => $file->store('products', 'public')]);
            $result[$old === null ? 'added' : 'replaced']++;

            // Colors may share one photo: the old file goes only when nothing uses it any more.
            if ($old !== null && ! ProductVariant::query()->where('image_path', $old)->exists()) {
                Storage::disk('public')->delete($old);
            }
        }

        return $result;
    }

    /** File names cannot hold characters like «/», so both sides swap them for a dash. */
    private function key(string $value): string
    {
        return Str::lower(preg_replace('~[\\\\/:*?"<>|\s]+~u', '-', trim($value)));
    }
}
