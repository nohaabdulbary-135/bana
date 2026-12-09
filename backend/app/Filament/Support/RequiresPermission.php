<?php

namespace App\Filament\Support;

/**
 * Opens a resource only to staff whose role grants `static::$permission` (SRS §4).
 * Use it in a Resource that declares `protected static string $permission = '...'` (keys in Role::PERMISSIONS).
 */
trait RequiresPermission
{
    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission(static::$permission) ?? false;
    }
}
