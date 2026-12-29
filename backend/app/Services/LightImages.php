<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Store photos staff upload as two light WebP copies, whatever size they come in: a large one for the product page
 * and a small one for lists. The path kept in the database is the large copy, `x.lg.webp`; its small one is always
 * beside it as `x.sm.webp`, so no request has to look for files. A photo that cannot be shrunk is stored as it came.
 */
class LightImages
{
    // Longest side in pixels: about twice (a sharp screen) what the app shows.
    private const LARGE = 1200;

    private const SMALL = 600;

    /** High on purpose: photos sell the frames, and 90 adds only about a tenth to the size of 82. */
    private const QUALITY = 90;

    /** Past this a photo would need too much memory to open. */
    private const MAX_PIXELS = 50_000_000;

    /** @return string Path on the public disk. */
    public static function store(UploadedFile $file, string $directory): string
    {
        return self::make((string) $file->getRealPath(), $directory) ?? $file->store($directory, 'public');
    }

    /** Null when the photo cannot be shrunk here; nothing is written then. */
    public static function make(string $source, string $directory): ?string
    {
        $limit = ini_get('memory_limit');

        try {
            $info = getimagesize($source);
            if ($info === false || $info[0] * $info[1] > self::MAX_PIXELS || ! function_exists('imagewebp')) {
                return null;
            }

            // An opened photo takes far more memory than its file: raise the limit for this step only.
            if ($limit !== '-1' && ini_parse_quantity((string) $limit) < 512 * 1024 * 1024) {
                ini_set('memory_limit', '512M');
            }
            $image = imagecreatefromstring((string) file_get_contents($source));
            $image = $image === false ? null : self::upright($image, $source, $info[2]);
            if ($image === null) {
                return null;
            }

            $large = self::webp($image, self::LARGE);
            $small = self::webp($image, self::SMALL);
            $path = trim($directory, '/').'/'.Str::random(40).'.lg.webp';

            return Storage::disk('public')->put(self::small($path), $small) && Storage::disk('public')->put($path, $large) ? $path : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            unset($image);
            @ini_set('memory_limit', (string) $limit);
        }
    }

    /** The small copy of a stored photo, or the photo itself when it has none. */
    public static function small(?string $path): ?string
    {
        return $path !== null && str_ends_with($path, '.lg.webp') ? Str::replaceLast('.lg.webp', '.sm.webp', $path) : $path;
    }

    /** @param  iterable<string>  $paths */
    public static function delete(iterable $paths): void
    {
        Storage::disk('public')->delete(collect($paths)->flatMap(fn (string $path): array => [$path, self::small($path)])->unique()->values()->all());
    }

    private static function webp(GdImage $image, int $longest): string
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $longest / max($width, $height));
        $copy = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

        // Keep the transparent background instead of turning it black.
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, imagesx($copy), imagesy($copy), $width, $height);

        ob_start();
        imagewebp($copy, null, self::QUALITY);

        return (string) ob_get_clean();
    }

    /** Phone cameras store a sideways photo plus a note to turn it; WebP loses the note, so turn it for real. */
    private static function upright(GdImage $image, string $source, int $type): ?GdImage
    {
        if ($type !== IMAGETYPE_JPEG) {
            return $image;
        }
        if (! function_exists('exif_read_data')) {
            return null;
        }

        $degrees = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($source)['Orientation'] ?? 1] ?? 0;

        return $degrees === 0 ? $image : (imagerotate($image, $degrees, 0) ?: null);
    }
}
