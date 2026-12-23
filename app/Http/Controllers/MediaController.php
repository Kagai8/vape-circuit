<?php

namespace App\Http\Controllers;

use App\Support\CatalogueMedia;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController extends Controller
{
    public function __invoke(string $path): BinaryFileResponse
    {
        if (str_contains($path, '..') || (! str_starts_with($path, 'catalogue/') && ! str_starts_with($path, 'content/'))) {
            abort(404);
        }

        $disk = Storage::disk(CatalogueMedia::disk());

        if (! $disk->exists($path)) {
            abort(404);
        }

        return response()->file($disk->path($path), [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
