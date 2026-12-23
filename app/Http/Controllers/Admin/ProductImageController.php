<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Catalogue\ImagePipeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductImageController extends Controller
{
    public function __construct(private readonly ImagePipeline $images) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        $maxFiles = 10;
        $maxKb = (int) config('catalogue.max_upload_kb', 5120);

        if ($request->hasFile('images')) {
            $validated = $request->validate([
                'images' => ['required', 'array', 'min:1', 'max:'.$maxFiles],
                'images.*' => [
                    'required',
                    'file',
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:'.$maxKb,
                ],
                'alt_text' => ['nullable', 'string', 'max:255'],
                'is_primary' => ['sometimes', 'boolean'],
                'primary_index' => ['nullable', 'integer', 'min:0', 'max:'.($maxFiles - 1)],
            ]);

            $files = $request->file('images');
            $altText = trim((string) ($validated['alt_text'] ?? ''));
            $primaryIndex = $request->filled('primary_index')
                ? (int) $validated['primary_index']
                : ($request->boolean('is_primary') ? 0 : null);
            $storedFiles = [];

            try {
                foreach ($files as $file) {
                    $storedFiles[] = $this->images->storeUploadedFile(
                        $file,
                        "catalogue/products/{$product->id}",
                    );
                }
            } catch (\InvalidArgumentException $exception) {
                foreach ($storedFiles as $stored) {
                    $this->images->delete($stored['path'], $stored['original_path']);
                }

                throw ValidationException::withMessages(['images' => $exception->getMessage()]);
            }

            $existingCount = $product->images()->count();
            $max = $product->images()->max('position');
            $position = $max === null ? 0 : (int) $max + 1;

            DB::transaction(function () use ($product, $storedFiles, $altText, $existingCount, $primaryIndex, $position): void {
                if ($primaryIndex !== null) {
                    $product->images()->update(['is_primary' => false]);
                }

                foreach ($storedFiles as $index => $stored) {
                    $makePrimary = $primaryIndex !== null
                        ? $index === $primaryIndex
                        : ($existingCount === 0 && $index === 0);

                    $product->images()->create([
                        'path' => $stored['path'],
                        'original_path' => $stored['original_path'],
                        'alt_text' => $altText !== '' ? $altText : $product->name,
                        'width' => $stored['width'],
                        'height' => $stored['height'],
                        'position' => $position + $index,
                        'is_primary' => $makePrimary,
                    ]);
                }
            });

            $count = count($storedFiles);

            return back()->with('success', $count === 1 ? 'Image uploaded.' : "{$count} images uploaded.");
        }

        $validated = $request->validate([
            'image' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.$maxKb,
            ],
            'alt_text' => ['required', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        try {
            $stored = $this->images->storeUploadedFile($request->file('image'), "catalogue/products/{$product->id}");
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['image' => $exception->getMessage()]);
        }

        $existingCount = $product->images()->count();
        $max = $product->images()->max('position');
        $makePrimary = $existingCount === 0 || $request->boolean('is_primary');

        DB::transaction(function () use ($product, $stored, $validated, $makePrimary, $max): void {
            if ($makePrimary) {
                $product->images()->update(['is_primary' => false]);
            }

            $product->images()->create([
                'path' => $stored['path'],
                'original_path' => $stored['original_path'],
                'alt_text' => trim($validated['alt_text']),
                'width' => $stored['width'],
                'height' => $stored['height'],
                'position' => $max === null ? 0 : (int) $max + 1,
                'is_primary' => $makePrimary,
            ]);
        });

        return back()->with('success', 'Image uploaded.');
    }

    public function update(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        $this->ensureOwnership($product, $image);

        $validated = $request->validate([
            'alt_text' => ['required', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($product, $image, $validated, $request): void {
            $image->alt_text = trim($validated['alt_text']);
            $image->save();

            if ($request->boolean('is_primary')) {
                $product->images()->where('id', '!=', $image->id)->update(['is_primary' => false]);
                $image->is_primary = true;
                $image->save();
            }
        });

        return back()->with('success', 'Image updated.');
    }

    public function primary(Product $product, ProductImage $image): RedirectResponse
    {
        $this->ensureOwnership($product, $image);

        DB::transaction(function () use ($product, $image): void {
            $product->images()->update(['is_primary' => false]);
            $image->is_primary = true;
            $image->save();
        });

        return back()->with('success', 'Primary image updated.');
    }

    public function move(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        $this->ensureOwnership($product, $image);

        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        DB::transaction(function () use ($product, $image, $direction): void {
            $all = $product->images()->reorder()->orderBy('position')->orderBy('id')->get()->values();
            $index = $all->search(fn (ProductImage $item): bool => $item->id === $image->id);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $target < 0 || $target >= $all->count()) {
                return;
            }

            $items = $all->all();
            [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

            foreach ($items as $position => $item) {
                $item->position = $position;
                $item->save();
            }
        });

        return back()->with('success', 'Image order updated.');
    }

    public function destroy(Product $product, ProductImage $image): RedirectResponse
    {
        $this->ensureOwnership($product, $image);

        $wasPrimary = $image->is_primary;
        $this->images->delete($image->path, $image->original_path);
        $image->delete();

        if ($wasPrimary) {
            $next = $product->images()->reorder()->orderBy('position')->orderBy('id')->first();

            if ($next !== null) {
                $next->is_primary = true;
                $next->save();
            }
        }

        return back()->with('success', 'Image removed.');
    }

    private function ensureOwnership(Product $product, ProductImage $image): void
    {
        if ($image->product_id !== $product->id) {
            abort(404);
        }
    }
}
