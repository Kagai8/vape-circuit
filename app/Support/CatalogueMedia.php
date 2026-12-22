<?php

namespace App\Support;

final class CatalogueMedia
{
    public static function disk(): string
    {
        return (string) config('catalogue.disk', 'public');
    }

    public static function derivativePath(string $basePath, int $width, string $format): string
    {
        return "{$basePath}-{$width}.{$format}";
    }

    public static function url(string $path): string
    {
        return '/media/'.ltrim($path, '/');
    }

    /**
     * @return list<int>
     */
    public static function widths(): array
    {
        $widths = array_map('intval', (array) config('catalogue.derivative_widths', [480, 960]));
        sort($widths);

        return array_values(array_unique($widths));
    }

    /**
     * @return array{jpeg: string, webp: string, jpeg_srcset: string, webp_srcset: string}
     */
    public static function derivatives(string $basePath): array
    {
        $widths = self::widths();
        $jpeg = [];
        $webp = [];

        foreach ($widths as $width) {
            $jpeg[] = self::url(self::derivativePath($basePath, $width, 'jpg'))." {$width}w";
            $webp[] = self::url(self::derivativePath($basePath, $width, 'webp'))." {$width}w";
        }

        $largest = $widths[count($widths) - 1] ?? 960;

        return [
            'jpeg' => self::url(self::derivativePath($basePath, $largest, 'jpg')),
            'webp' => self::url(self::derivativePath($basePath, $largest, 'webp')),
            'jpeg_srcset' => implode(', ', $jpeg),
            'webp_srcset' => implode(', ', $webp),
        ];
    }
}
