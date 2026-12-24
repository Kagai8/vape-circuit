<?php

namespace App\Support;

use Illuminate\Http\Request;

final class TablePagination
{
    public const ALL = 1000000;

    public const DEFAULT_PER_PAGE = 20;

    public static function resolve(Request $request, int $default = self::DEFAULT_PER_PAGE): int
    {
        $value = strtolower(trim((string) $request->query('per_page', '')));

        if ($value === 'all') {
            return self::ALL;
        }

        if (in_array($value, ['10', '20', '50'], true)) {
            return (int) $value;
        }

        return in_array($default, [10, 20, 50], true) ? $default : self::DEFAULT_PER_PAGE;
    }
}
