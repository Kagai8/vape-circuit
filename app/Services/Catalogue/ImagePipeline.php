<?php

namespace App\Services\Catalogue;

use App\Support\CatalogueMedia;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ImagePipeline
{
    private const MAX_PIXELS = 40_000_000;

    /**
     * @var array<int, string>
     */
    private const EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_GIF => 'gif',
    ];

    public function disk(): Filesystem
    {
        return Storage::disk(CatalogueMedia::disk());
    }

    /**
     * @return array{path: string, original_path: string, width: int, height: int}
     */
    public function storeUploadedFile(UploadedFile $file, string $directory): array
    {
        $contents = @file_get_contents($file->getRealPath());

        if ($contents === false || $contents === '') {
            throw new InvalidArgumentException('The image file could not be read.');
        }

        return $this->storeContents($contents, $directory);
    }

    /**
     * @return array{path: string, original_path: string, width: int, height: int}
     */
    public function storeContents(string $contents, string $directory): array
    {
        $info = @getimagesizefromstring($contents);

        if ($info === false || ! isset(self::EXTENSIONS[$info[2]])) {
            throw new InvalidArgumentException('The file is not a supported JPEG, PNG, WebP or GIF image.');
        }

        [$width, $height, $type] = $info;

        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new InvalidArgumentException('The image dimensions are not supported.');
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw new InvalidArgumentException('The image file is corrupt or unreadable.');
        }

        $basePath = trim($directory, '/').'/'.Str::ulid();
        $originalPath = "{$basePath}-original.".self::EXTENSIONS[$type];

        if (! $this->disk()->put($originalPath, $contents)) {
            throw new RuntimeException('The original image could not be stored.');
        }

        foreach (CatalogueMedia::widths() as $targetWidth) {
            $targetHeight = max(1, (int) round($height * ($targetWidth / $width)));
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

            if ($canvas === false) {
                throw new RuntimeException('The image derivative could not be created.');
            }

            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            $jpegPath = CatalogueMedia::derivativePath($basePath, $targetWidth, 'jpg');
            $jpegData = $this->capture(fn () => imagejpeg($canvas, null, 82));

            if (! $this->disk()->put($jpegPath, $jpegData)) {
                throw new RuntimeException('The JPEG derivative could not be stored.');
            }

            if (! function_exists('imagewebp')) {
                throw new RuntimeException('WebP support is not available in this PHP build.');
            }

            $webpPath = CatalogueMedia::derivativePath($basePath, $targetWidth, 'webp');
            $webpData = $this->capture(fn () => imagewebp($canvas, null, 80));

            if (! $this->disk()->put($webpPath, $webpData)) {
                throw new RuntimeException('The WebP derivative could not be stored.');
            }
        }

        return [
            'path' => $basePath,
            'original_path' => $originalPath,
            'width' => $width,
            'height' => $height,
        ];
    }

    public function delete(string $basePath, ?string $originalPath = null): void
    {
        $paths = [];

        foreach (CatalogueMedia::widths() as $width) {
            $paths[] = CatalogueMedia::derivativePath($basePath, $width, 'jpg');
            $paths[] = CatalogueMedia::derivativePath($basePath, $width, 'webp');
        }

        if ($originalPath !== null) {
            $paths[] = $originalPath;
        } else {
            foreach (['jpg', 'png', 'webp', 'gif'] as $extension) {
                $paths[] = "{$basePath}-original.{$extension}";
            }
        }

        $this->disk()->delete(array_values(array_unique($paths)));
    }

    private function capture(callable $encode): string
    {
        ob_start();
        $encode();
        $data = ob_get_clean();

        if ($data === false || $data === '') {
            throw new RuntimeException('The image derivative could not be encoded.');
        }

        return $data;
    }
}
