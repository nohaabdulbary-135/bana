<?php

namespace App\Http\Resources;

use Illuminate\Support\Facades\Storage;

/**
 * Public URL of an uploaded file (logo, product photo) as the API client should open it.
 *
 * Files on the local `public` disk are addressed with the host the client called the API on, not APP_URL:
 * a phone that reached the API at 192.168.x.x must not be handed `http://localhost/...` (its own localhost).
 * Cloud disks (S3) already return an absolute URL and are used as is.
 */
class PublicFileUrl
{
    public static function for(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $disk = Storage::disk('public');

        if (config('filesystems.disks.public.driver') !== 'local' || ! app()->bound('request')) {
            return $disk->url($path);
        }

        return request()->getSchemeAndHttpHost().'/storage/'.ltrim($path, '/');
    }
}
