<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The panel's home. Each block is a widget that hides itself from staff who may not see its data.
 */
class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'الرئيسية';

    /** The greeting is the page's heading. */
    public function getHeading(): string|Htmlable
    {
        return '';
    }
}
