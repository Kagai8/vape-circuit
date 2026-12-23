<?php

namespace App\Services\Operations;

use Carbon\CarbonImmutable;

class BackupStatusService
{
    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        return $this->latest();
    }

    /**
     * @return array<string, mixed>
     */
    public function latest(): array
    {
        $directory = (string) config('operations.backup_dir');
        $directories = is_dir($directory)
            ? (glob(rtrim($directory, '/').'/backup-*', GLOB_ONLYDIR) ?: [])
            : [];

        usort($directories, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        $latest = $directories[0] ?? null;

        if ($latest === null) {
            return [
                'directory' => $directory,
                'readable' => is_dir($directory),
                'count' => 0,
                'status' => 'warn',
                'status_label' => 'No backup found',
                'detail' => is_dir($directory)
                    ? 'No backup-* folders were found in the configured backup directory.'
                    : 'The configured backup directory is not visible from the app container. Mount it or set BACKUP_STATUS_DIR.',
                'latest' => null,
            ];
        }

        $files = glob($latest.'/*') ?: [];
        $size = 0;
        $hasDatabase = false;
        $hasUploads = false;

        foreach ($files as $file) {
            if (is_file($file)) {
                $size += filesize($file) ?: 0;
                $hasDatabase = $hasDatabase || str_starts_with(basename($file), 'database');
                $hasUploads = $hasUploads || str_starts_with(basename($file), 'uploads');
            }
        }

        $createdAt = CarbonImmutable::createFromTimestamp(filemtime($latest) ?: time());
        $ageHours = $createdAt->diffInHours(now());
        $stale = $ageHours > 48;
        $checksums = is_file($latest.'/SHA256SUMS');
        $manifest = is_file($latest.'/manifest.txt')
            ? trim((string) file_get_contents($latest.'/manifest.txt'))
            : null;

        return [
            'directory' => $directory,
            'readable' => true,
            'count' => count($directories),
            'status' => $stale ? 'warn' : 'ok',
            'status_label' => $stale ? 'Backup is stale' : 'Backup present',
            'detail' => $stale
                ? "Latest backup is {$ageHours} hours old (older than 48 hours)."
                : 'Latest backup is within the 48-hour freshness window.',
            'latest' => [
                'name' => basename($latest),
                'path' => $latest,
                'created_at_label' => $createdAt->timezone(config('app.timezone'))->format('j M Y, g:ia'),
                'age_hours' => $ageHours,
                'size_bytes' => $size,
                'size_label' => $this->formatSize($size),
                'has_database' => $hasDatabase,
                'has_uploads' => $hasUploads,
                'checksums_verified_file' => $checksums,
                'manifest' => $manifest,
            ],
        ];
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2).' GB';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
