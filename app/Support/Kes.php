<?php

namespace App\Support;

final class Kes
{
    public static function format(float|int|string|null $amount): string
    {
        $value = (float) ($amount ?? 0);
        $decimals = abs($value - round($value)) > 0.0001 ? 2 : 0;

        return 'KES '.number_format($value, $decimals);
    }
}
