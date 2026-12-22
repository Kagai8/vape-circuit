<?php

namespace App\Services\Catalogue;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class RemoteImageDownloader
{
    private const MAX_REDIRECTS = 3;

    public function download(string $url): string
    {
        $current = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $this->assertPublicUrl($current);

            try {
                $response = Http::timeout(20)
                    ->connectTimeout(8)
                    ->withHeaders([
                        'Accept' => 'image/webp,image/png,image/jpeg,image/gif,*/*;q=0.5',
                        'User-Agent' => 'VapeCircuitImporter/1.0',
                    ])
                    ->withOptions(['allow_redirects' => false])
                    ->get($current);
            } catch (\Throwable $exception) {
                throw new RuntimeException('The image could not be downloaded.', 0, $exception);
            }

            if ($response->status() >= 300 && $response->status() < 400) {
                $location = $response->header('Location');

                if (! is_string($location) || trim($location) === '') {
                    throw new RuntimeException('The image server returned an invalid redirect.');
                }

                $current = $this->resolveRedirect($current, trim($location));

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException("The image server responded with HTTP {$response->status()}.");
            }

            $contentType = strtolower(trim((string) $response->header('Content-Type')));

            if ($contentType !== '' && ! str_starts_with($contentType, 'image/')) {
                throw new RuntimeException('The URL did not return an image.');
            }

            $declaredLength = $response->header('Content-Length');

            if (is_numeric($declaredLength) && (int) $declaredLength > $this->maxBytes()) {
                throw new RuntimeException('The image is larger than the allowed limit.');
            }

            $body = $response->body();

            if (strlen($body) > $this->maxBytes()) {
                throw new RuntimeException('The image is larger than the allowed limit.');
            }

            $info = @getimagesizefromstring($body);

            if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
                throw new RuntimeException('The URL did not return a valid JPEG, PNG, WebP or GIF image.');
            }

            return $body;
        }

        throw new RuntimeException('The image URL redirected too many times.');
    }

    private function assertPublicUrl(string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            throw new RuntimeException('The image URL is invalid.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Only http and https image URLs are allowed.');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if ($host === '') {
            throw new RuntimeException('The image URL is missing a host.');
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new RuntimeException('Local image hosts are not allowed.');
        }

        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            throw new RuntimeException('Only standard web ports are allowed for image downloads.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $this->assertPublicIp($host);

            return;
        }

        $ips = gethostbynamel($host);

        if ($ips === false || $ips === []) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                $this->assertPublicIp($host);

                return;
            }

            throw new RuntimeException('The image host could not be resolved.');
        }

        foreach ($ips as $ip) {
            $this->assertPublicIp($ip);
        }
    }

    private function assertPublicIp(string $ip): void
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

        if (filter_var($ip, FILTER_VALIDATE_IP) === false
            || filter_var($ip, FILTER_VALIDATE_IP, $flags) === false) {
            throw new RuntimeException('Private or reserved image hosts are not allowed.');
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);

            foreach ([
                ['100.64.0.0', 10],
                ['192.0.0.0', 24],
                ['198.18.0.0', 15],
                ['198.51.100.0', 24],
                ['203.0.113.0', 24],
                ['224.0.0.0', 4],
                ['240.0.0.0', 4],
            ] as [$base, $bits]) {
                $baseLong = ip2long($base);

                if ($baseLong !== false && ($long >> (32 - $bits)) === ($baseLong >> (32 - $bits))) {
                    throw new RuntimeException('Private or reserved image hosts are not allowed.');
                }
            }
        }

        $lower = strtolower($ip);

        if (str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd') || str_starts_with($lower, 'fe80') || $lower === '::1' || $lower === '::') {
            throw new RuntimeException('Private or reserved image hosts are not allowed.');
        }
    }

    private function resolveRedirect(string $baseUrl, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($baseUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }

        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }

        $path = $parts['path'] ?? '/';
        $directory = rtrim(substr($path, 0, (int) strrpos($path, '/')), '/');

        return "{$scheme}://{$host}{$port}{$directory}/{$location}";
    }

    private function maxBytes(): int
    {
        return (int) config('catalogue.max_download_bytes', 8 * 1024 * 1024);
    }
}
