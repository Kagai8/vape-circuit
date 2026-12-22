<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Catalogue\ImagePipeline;
use App\Support\CatalogueMedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(private readonly ImagePipeline $images) {}

    public function index(): Response
    {
        $all = Category::query()
            ->withCount(['products', 'children'])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $shape = fn (Category $category): array => [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'url' => $category->urlPath(),
            'description' => $category->description,
            'image' => $this->thumbnail($category),
            'is_active' => (bool) $category->is_active,
            'position' => (int) $category->position,
            'products_count' => (int) ($category->products_count ?? 0),
            'children_count' => (int) ($category->children_count ?? 0),
        ];

        $tree = $all->whereNull('parent_id')->values()->map(function (Category $root) use ($all, $shape): array {
            return [
                ...$shape($root),
                'children' => $all->where('parent_id', $root->id)->values()->map(fn (Category $child): array => [
                    ...$shape($child),
                    'children' => [],
                ])->all(),
            ];
        })->all();

        return Inertia::render('admin/categories/index', [
            'categories' => $tree,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/categories/form', [
            'category' => null,
            'parents' => $this->parentOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateCategory($request);
        $parentId = $this->validatedParentId($data['parent_id'] ?? null, null);
        $slug = $this->uniqueSlug($data['slug'] ?? '', $data['name'], null);
        $imagePath = null;

        if ($request->hasFile('image')) {
            try {
                $stored = $this->images->storeUploadedFile($request->file('image'), 'catalogue/categories');
                $imagePath = $stored['path'];
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['image' => $exception->getMessage()]);
            }
        }

        Category::create([
            'parent_id' => $parentId,
            'name' => trim($data['name']),
            'slug' => $slug,
            'description' => $this->nullableTrim($data['description'] ?? null),
            'image_path' => $imagePath,
            'meta_title' => $this->nullableTrim($data['meta_title'] ?? null),
            'meta_description' => $this->nullableTrim($data['meta_description'] ?? null),
            'position' => $this->nextPosition($parentId),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return redirect()->route('admin.categories.index')->with('success', 'Category created.');
    }

    public function edit(Category $category): Response
    {
        $hasChildren = $category->children()->exists();

        return Inertia::render('admin/categories/form', [
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'parent_id' => $category->parent_id,
                'description' => $category->description,
                'meta_title' => $category->meta_title,
                'meta_description' => $category->meta_description,
                'is_active' => (bool) $category->is_active,
                'position' => (int) $category->position,
                'url' => $category->urlPath(),
                'image' => $category->image(),
                'has_children' => $hasChildren,
                'products_count' => $category->products()->count(),
            ],
            'parents' => $this->parentOptions($category),
        ]);
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validateCategory($request, $category);
        $parentId = $this->validatedParentId($data['parent_id'] ?? null, $category);
        $slugInput = trim((string) ($data['slug'] ?? ''));
        $slug = $slugInput !== ''
            ? $this->uniqueSlug($slugInput, $data['name'], $category->id)
            : $category->slug;
        $oldImageBase = $category->image_path;
        $oldImageOriginal = null;
        $newImageBase = null;
        $removeImage = (bool) ($data['remove_image'] ?? false);

        if ($request->hasFile('image')) {
            try {
                $stored = $this->images->storeUploadedFile($request->file('image'), 'catalogue/categories');
                $newImageBase = $stored['path'];
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['image' => $exception->getMessage()]);
            }
        }

        $category->fill([
            'parent_id' => $parentId,
            'name' => trim($data['name']),
            'slug' => $slug,
            'description' => $this->nullableTrim($data['description'] ?? null),
            'meta_title' => $this->nullableTrim($data['meta_title'] ?? null),
            'meta_description' => $this->nullableTrim($data['meta_description'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        if ($newImageBase !== null) {
            $category->image_path = $newImageBase;
        } elseif ($removeImage) {
            $category->image_path = null;
        }

        $category->save();

        if ($newImageBase !== null || $removeImage) {
            if ($oldImageBase !== null) {
                $this->images->delete($oldImageBase, $oldImageOriginal);
            }
        }

        return redirect()->route('admin.categories.edit', $category)->with('success', 'Category saved.');
    }

    public function move(Request $request, Category $category): RedirectResponse
    {
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        DB::transaction(function () use ($category, $direction): void {
            $siblings = Category::query()
                ->where('parent_id', $category->parent_id)
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->values();

            $index = $siblings->search(fn (Category $item): bool => $item->id === $category->id);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $target < 0 || $target >= $siblings->count()) {
                return;
            }

            $items = $siblings->all();
            [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

            foreach ($items as $position => $item) {
                $item->position = $position;
                $item->saveQuietly();
            }
        });

        return back()->with('success', 'Category order updated.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->children()->exists()) {
            throw ValidationException::withMessages([
                'category' => 'Move or delete this category’s subcategories first.',
            ]);
        }

        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => 'Move this category’s products to another category first.',
            ]);
        }

        if ($category->image_path !== null) {
            $this->images->delete($category->image_path);
        }

        $category->delete();

        return redirect()->route('admin.categories.index')->with('success', 'Category deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCategory(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'nullable',
                'string',
                'max:140',
                'alpha_dash',
                Rule::unique('categories', 'slug')->ignore($category?->id),
            ],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'remove_image' => ['sometimes', 'boolean'],
            'image' => [
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.(int) config('catalogue.max_upload_kb', 5120),
            ],
        ]);
    }

    private function validatedParentId(mixed $parentId, ?Category $category): ?int
    {
        if ($parentId === null || $parentId === '') {
            return null;
        }

        $parent = Category::query()->find((int) $parentId);

        if ($parent === null) {
            throw ValidationException::withMessages(['parent_id' => 'The selected parent category does not exist.']);
        }

        if ($parent->parent_id !== null) {
            throw ValidationException::withMessages(['parent_id' => 'Categories can only be nested one level deep.']);
        }

        if ($category !== null && $parent->id === $category->id) {
            throw ValidationException::withMessages(['parent_id' => 'A category cannot be its own parent.']);
        }

        if ($category !== null && $category->children()->exists()) {
            throw ValidationException::withMessages(['parent_id' => 'A category with subcategories cannot become a subcategory.']);
        }

        return $parent->id;
    }

    private function uniqueSlug(string $slugInput, string $name, ?int $ignoreId): string
    {
        $base = trim($slugInput) !== '' ? trim($slugInput) : Str::slug($name);
        $base = Str::limit($base !== '' ? $base : 'category', 130, '');
        $slug = $base;
        $counter = 2;

        while (Category::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = Str::limit($base, 130 - strlen((string) $counter) - 1, '').'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    private function nextPosition(?int $parentId): int
    {
        $max = Category::query()
            ->where('parent_id', $parentId)
            ->max('position');

        return $max === null ? 0 : (int) $max + 1;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function thumbnail(Category $category): ?array
    {
        if ($category->image_path === null) {
            return null;
        }

        $urls = CatalogueMedia::derivatives($category->image_path);

        return [
            'id' => null,
            'alt' => $category->name,
            'width' => null,
            'height' => null,
            'jpeg' => $urls['jpeg'],
            'webp' => $urls['webp'],
            'jpeg_srcset' => $urls['jpeg_srcset'],
            'webp_srcset' => $urls['webp_srcset'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parentOptions(?Category $category = null): array
    {
        $roots = Category::query()
            ->whereNull('parent_id')
            ->when($category !== null, fn ($query) => $query->where('id', '!=', $category->id))
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'name', 'slug']);

        return $roots->map(fn (Category $root): array => [
            'id' => $root->id,
            'name' => $root->name,
            'url' => $root->urlPath(),
        ])->all();
    }
}
