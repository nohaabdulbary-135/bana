<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

/**
 * Turns raw Excel/CSV cells into clean values.
 */
trait ReadsSheetCells
{
    private function key(string $value): string
    {
        return Str::lower(trim($value));
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function wholeNumber(mixed $value): ?int
    {
        $number = $this->amount($value);

        return $number !== null && floor($number) === $number ? (int) $number : null;
    }

    private function amount(mixed $value): ?float
    {
        $text = str_replace(' ', '', $this->text($value));

        // A comma is only accepted between thousands: «12,50» would otherwise import as 1250.
        if (preg_match('/[,٬]/u', $text) && ! preg_match('/^-?\d{1,3}([,٬]\d{3})+(\.\d+)?$/u', $text)) {
            return null;
        }
        $text = str_replace([',', '٬'], '', $text);

        return is_numeric($text) ? (float) $text : null;
    }
}
