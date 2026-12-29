<?php

namespace App\Console\Commands;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\ProductVariant;
use App\Services\LightImages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Light copies for photos uploaded before the dashboard made them. Safe to run again: finished photos are skipped.
 */
class ShrinkImages extends Command
{
    protected $signature = 'bana:shrink-images';

    protected $description = 'Replace older product, brand and offer photos with light WebP copies';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $done = 0;
        $kept = [];

        foreach ([[ProductVariant::class, 'image_path', 'products'], [Brand::class, 'logo_path', 'brands'], [Banner::class, 'image_path', 'banners']] as [$model, $column, $directory]) {
            foreach ($model::query()->whereNotNull($column)->where($column, 'not like', '%.lg.webp')->distinct()->pluck($column) as $old) {
                $new = $disk->exists($old) ? LightImages::make($disk->path($old), $directory) : null;
                if ($new === null) {
                    $kept[] = $old;

                    continue;
                }

                // Colors may share one photo, so every row moves before the old file goes.
                $model::query()->where($column, $old)->update([$column => $new]);
                $disk->delete($old);
                $done++;
            }
        }

        $this->info("تم تصغير {$done} صورة.");
        if ($kept !== []) {
            $this->warn('بقيت كما هي (الملف مفقود أو لا يمكن تصغيره): '.implode('، ', $kept));
        }

        return self::SUCCESS;
    }
}
