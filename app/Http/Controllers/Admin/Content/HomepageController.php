<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\HomepageSectionItem;
use App\Models\Product;
use App\Services\Catalogue\ImagePipeline;
use App\Services\Content\ContentService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HomepageController extends Controller
{
    public function __construct(
        private readonly ContentService $content,
        private readonly ImagePipeline $images,
    ) {}

    public function index(): Response
    {
        $sections = HomepageSection::query()
            ->with(['items' => fn ($query) => $query->with(['product:id,name,slug', 'category:id,name,slug'])->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $products = Product::query()
            ->visible()
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'category_id'])
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'label' => $product->name.($product->category ? " — {$product->category->name}" : ''),
            ])
            ->values()
            ->all();

        $categories = Category::query()
            ->where('is_active', true)
            ->with('parent:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'parent_id'])
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'label' => ($category->parent ? "{$category->parent->name} / " : '').$category->name,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/content/homepage/index', [
            'sections' => $sections->map(fn (HomepageSection $section): array => $this->presentSection($section))->all(),
            'types' => collect(HomepageSection::TYPES)
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'productOptions' => $products,
            'categoryOptions' => $categories,
        ]);
    }

    public function storeSection(Request $request): RedirectResponse
    {
        $validated = $this->validateSection($request, true);
        $this->assertScheduleValid($validated['starts_at'] ?? null, $validated['ends_at'] ?? null);
        $nextOrder = (int) HomepageSection::query()->max('sort_order') + 1;

        $image = null;

        if ($request->hasFile('image')) {
            $this->assertAltPresent($validated['image_alt'] ?? null);
            $image = $this->storeImage($request->file('image'));
        }

        $settings = $this->extractSettings($validated, []);

        $section = HomepageSection::query()->create([
            ...$this->sectionFields($validated, true),
            'type' => $validated['type'],
            'image_path' => $image['path'] ?? null,
            'image_original_path' => $image['original_path'] ?? null,
            'image_width' => $image['width'] ?? null,
            'image_height' => $image['height'] ?? null,
            'settings' => $settings,
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => $nextOrder,
        ]);

        if ($section->image_path !== null) {
            $this->assertAltPresent($section->image_alt);
        }

        $label = HomepageSection::TYPES[$section->type] ?? ucfirst($section->type);

        return redirect()
            ->route('admin.content.homepage.index')
            ->with('success', "{$label} section added.");
    }

    public function updateSection(Request $request, HomepageSection $section): RedirectResponse
    {
        $validated = $this->validateSection($request, false);
        $oldImagePath = $section->image_path;
        $oldImageOriginal = $section->image_original_path;
        $fields = $this->sectionFields($validated, false);

        if (array_key_exists('type', $validated)) {
            $fields['type'] = $validated['type'];
        }

        $currentSettings = is_array($section->settings) ? $section->settings : [];
        $settings = $this->extractSettings($validated, $currentSettings);

        $removeImage = $request->boolean('remove_image');
        $newImage = null;

        if ($request->hasFile('image')) {
            $alt = trim((string) ($validated['image_alt'] ?? $section->image_alt ?? ''));

            if ($alt === '') {
                throw ValidationException::withMessages([
                    'image_alt' => 'Describe the image for visitors using assistive technology.',
                ]);
            }

            $newImage = $this->storeImage($request->file('image'));
            $fields['image_path'] = $newImage['path'];
            $fields['image_original_path'] = $newImage['original_path'];
            $fields['image_width'] = $newImage['width'];
            $fields['image_height'] = $newImage['height'];
            $fields['image_alt'] = $alt;
        } elseif ($removeImage) {
            $fields['image_path'] = null;
            $fields['image_original_path'] = null;
            $fields['image_width'] = null;
            $fields['image_height'] = null;
            $fields['image_alt'] = $this->nullableTrim($validated['image_alt'] ?? null);
        } else {
            $alt = array_key_exists('image_alt', $validated)
                ? $this->nullableTrim($validated['image_alt'])
                : $section->image_alt;

            if ($section->image_path !== null && trim((string) $alt) === '') {
                throw ValidationException::withMessages([
                    'image_alt' => 'An image description is required while this section has an image.',
                ]);
            }

            if (array_key_exists('image_alt', $validated)) {
                $fields['image_alt'] = $alt;
            }
        }

        $startsAt = array_key_exists('starts_at', $validated)
            ? $validated['starts_at']
            : $section->starts_at;
        $endsAt = array_key_exists('ends_at', $validated)
            ? $validated['ends_at']
            : $section->ends_at;

        $this->assertScheduleValid($startsAt, $endsAt);

        if (array_key_exists('starts_at', $validated)) {
            $fields['starts_at'] = $startsAt;
        }

        if (array_key_exists('ends_at', $validated)) {
            $fields['ends_at'] = $endsAt;
        }

        $fields['settings'] = $settings;

        if ($request->has('is_active')) {
            $fields['is_active'] = $request->boolean('is_active');
        }

        if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
            $fields['sort_order'] = (int) $validated['sort_order'];
        }

        $section->fill($fields);
        $section->save();

        $replacedOldImage = $newImage !== null || $removeImage;

        if ($replacedOldImage && $oldImagePath !== null) {
            $this->images->delete($oldImagePath, $oldImageOriginal);
        }

        return redirect()
            ->route('admin.content.homepage.index')
            ->with('success', 'Homepage section updated.');
    }

    public function destroySection(HomepageSection $section): RedirectResponse
    {
        if ($section->image_path !== null) {
            $this->images->delete($section->image_path, $section->image_original_path);
        }

        foreach ($section->items as $item) {
            if ($item->image_path !== null) {
                $this->images->delete($item->image_path, $item->image_original_path);
            }
        }

        $label = HomepageSection::TYPES[$section->type] ?? ucfirst($section->type);
        $section->delete();

        return redirect()
            ->route('admin.content.homepage.index')
            ->with('success', "{$label} section removed.");
    }

    public function moveSection(Request $request, HomepageSection $section): RedirectResponse
    {
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        DB::transaction(function () use ($section, $direction): void {
            $all = HomepageSection::query()->orderBy('sort_order')->orderBy('id')->get()->values();
            $index = $all->search(fn (HomepageSection $item): bool => $item->id === $section->id);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $target < 0 || $target >= $all->count()) {
                return;
            }

            $items = $all->all();
            [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

            foreach ($items as $position => $item) {
                $item->sort_order = $position + 1;
                $item->save();
            }
        });

        return back()->with('success', 'Homepage section order updated.');
    }

    public function storeItem(Request $request, HomepageSection $section): RedirectResponse
    {
        $validated = $this->validateItem($request);

        $this->assertItemHasContent($validated, null);

        $image = null;

        if ($request->hasFile('image')) {
            $this->assertAltPresent($validated['image_alt'] ?? null);
            $image = $this->storeImage($request->file('image'));
        }

        $nextOrder = (int) $section->items()->max('sort_order') + 1;

        $item = $section->items()->create([
            ...$this->itemFields($validated),
            'image_path' => $image['path'] ?? null,
            'image_original_path' => $image['original_path'] ?? null,
            'image_width' => $image['width'] ?? null,
            'image_height' => $image['height'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => $nextOrder,
        ]);

        if ($item->image_path !== null) {
            $this->assertAltPresent($item->image_alt);
        }

        return redirect()
            ->route('admin.content.homepage.index')
            ->with('success', 'Item added to the section.');
    }

    public function updateItem(Request $request, HomepageSectionItem $item): RedirectResponse
    {
        $validated = $this->validateItem($request);
        $oldImagePath = $item->image_path;
        $oldImageOriginal = $item->image_original_path;
        $fields = $this->itemFields($validated, false);

        $this->assertItemHasContent($validated, $item);

        $removeImage = $request->boolean('remove_image');
        $newImage = null;

        if ($request->hasFile('image')) {
            $alt = trim((string) ($validated['image_alt'] ?? $item->image_alt ?? ''));

            if ($alt === '') {
                throw ValidationException::withMessages([
                    'image_alt' => 'Describe the image for visitors using assistive technology.',
                ]);
            }

            $newImage = $this->storeImage($request->file('image'));
            $fields['image_path'] = $newImage['path'];
            $fields['image_original_path'] = $newImage['original_path'];
            $fields['image_width'] = $newImage['width'];
            $fields['image_height'] = $newImage['height'];
            $fields['image_alt'] = $alt;
        } elseif ($removeImage) {
            $fields['image_path'] = null;
            $fields['image_original_path'] = null;
            $fields['image_width'] = null;
            $fields['image_height'] = null;
            $fields['image_alt'] = $this->nullableTrim($validated['image_alt'] ?? null);
        } else {
            $alt = array_key_exists('image_alt', $validated)
                ? $this->nullableTrim($validated['image_alt'])
                : $item->image_alt;

            if ($item->image_path !== null && trim((string) $alt) === '') {
                throw ValidationException::withMessages([
                    'image_alt' => 'An image description is required while this item has an image.',
                ]);
            }

            if (array_key_exists('image_alt', $validated)) {
                $fields['image_alt'] = $alt;
            }
        }

        if ($request->has('is_active')) {
            $fields['is_active'] = $request->boolean('is_active');
        }

        if (array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null) {
            $fields['sort_order'] = (int) $validated['sort_order'];
        }

        $item->fill($fields);
        $item->save();

        if (($newImage !== null || $removeImage) && $oldImagePath !== null) {
            $this->images->delete($oldImagePath, $oldImageOriginal);
        }

        return redirect()
            ->route('admin.content.homepage.index')
            ->with('success', 'Homepage item updated.');
    }

    public function destroyItem(HomepageSectionItem $item): RedirectResponse
    {
        if ($item->image_path !== null) {
            $this->images->delete($item->image_path, $item->image_original_path);
        }

        $item->delete();

        return redirect()
            ->route('admin.content.homepage.index')
            ->with('success', 'Homepage item removed.');
    }

    public function moveItem(Request $request, HomepageSectionItem $item): RedirectResponse
    {
        $direction = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ])['direction'];

        DB::transaction(function () use ($item, $direction): void {
            $all = HomepageSectionItem::query()
                ->where('homepage_section_id', $item->homepage_section_id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->values();
            $index = $all->search(fn (HomepageSectionItem $row): bool => $row->id === $item->id);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $target < 0 || $target >= $all->count()) {
                return;
            }

            $items = $all->all();
            [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

            foreach ($items as $position => $row) {
                $row->sort_order = $position + 1;
                $row->save();
            }
        });

        return back()->with('success', 'Section item order updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSection(HomepageSection $section): array
    {
        $settings = is_array($section->settings) ? $section->settings : [];

        return [
            'id' => $section->id,
            'type' => $section->type,
            'type_label' => HomepageSection::TYPES[$section->type] ?? ucfirst($section->type),
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'body' => $section->body,
            'image_url' => $this->content->mediaUrl($section->image_path),
            'image_alt' => $section->image_alt,
            'cta_label' => $section->cta_label,
            'cta_href' => $section->cta_href,
            'secondary_label' => $settings['secondary_label'] ?? null,
            'secondary_href' => $settings['secondary_href'] ?? null,
            'note' => $settings['note'] ?? null,
            'highlight' => $settings['highlight'] ?? null,
            'limit' => isset($settings['limit']) ? (int) $settings['limit'] : null,
            'is_active' => $section->is_active,
            'starts_at' => $section->starts_at?->format('Y-m-d\TH:i'),
            'ends_at' => $section->ends_at?->format('Y-m-d\TH:i'),
            'starts_at_label' => $section->starts_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            'ends_at_label' => $section->ends_at?->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            'sort_order' => $section->sort_order,
            'items' => $section->items->map(fn (HomepageSectionItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'category_id' => $item->category_id,
                'product_name' => $item->product?->name,
                'category_name' => $item->category?->name,
                'title' => $item->title,
                'subtitle' => $item->subtitle,
                'body' => $item->body,
                'href' => $item->href,
                'image_url' => $this->content->mediaUrl($item->image_path),
                'image_alt' => $item->image_alt,
                'is_active' => $item->is_active,
                'sort_order' => $item->sort_order,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSection(Request $request, bool $creating): array
    {
        return $request->validate([
            'type' => [$creating ? 'required' : 'sometimes', 'string', Rule::in(array_keys(HomepageSection::TYPES))],
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:250'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'image' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('catalogue.max_upload_kb', 5120)],
            'image_alt' => ['sometimes', 'nullable', 'string', 'max:160'],
            'remove_image' => ['sometimes', 'boolean'],
            'cta_label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'cta_href' => ['sometimes', 'nullable', 'string', 'max:300', $this->safeHrefRule()],
            'secondary_label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'secondary_href' => ['sometimes', 'nullable', 'string', 'max:300', $this->safeHrefRule()],
            'note' => ['sometimes', 'nullable', 'string', 'max:250'],
            'highlight' => ['sometimes', 'nullable', 'string', 'max:300'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:12'],
            'settings' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
        ], [
            'type.in' => 'Choose a supported homepage section type.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sectionFields(array $validated, bool $creating): array
    {
        $fields = [];

        foreach (['title', 'subtitle', 'body', 'image_alt', 'cta_label'] as $field) {
            if (array_key_exists($field, $validated)) {
                $fields[$field] = $field === 'body'
                    ? $this->nullableBody($validated[$field])
                    : $this->nullableTrim($validated[$field]);
            }
        }

        if (array_key_exists('cta_href', $validated)) {
            $fields['cta_href'] = ContentService::safeHref($validated['cta_href']);
        }

        if (array_key_exists('starts_at', $validated)) {
            $fields['starts_at'] = $validated['starts_at'];
        }

        if (array_key_exists('ends_at', $validated)) {
            $fields['ends_at'] = $validated['ends_at'];
        }

        if ($creating) {
            $fields += [
                'title' => null,
                'subtitle' => null,
                'body' => null,
                'image_alt' => null,
                'cta_label' => null,
                'cta_href' => null,
            ];
        }

        return $fields;
    }

    private function extractSettings(array $validated, array $current): array
    {
        $settings = $current;

        if (isset($validated['settings']) && is_array($validated['settings'])) {
            $settings = array_merge($settings, $validated['settings']);
        }

        foreach (['secondary_label', 'secondary_href', 'note', 'highlight'] as $key) {
            if (array_key_exists($key, $validated)) {
                $settings[$key] = $this->nullableTrim($validated[$key]);
            }
        }

        if (isset($settings['secondary_href'])) {
            $settings['secondary_href'] = ContentService::safeHref($settings['secondary_href']);
        }

        if (array_key_exists('limit', $validated)) {
            $settings['limit'] = $validated['limit'] !== null
                ? max(1, min(12, (int) $validated['limit']))
                : null;
        }

        return array_filter($settings, fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request): array
    {
        return $request->validate([
            'product_id' => ['sometimes', 'nullable', 'integer', 'exists:products,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:250'],
            'body' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'href' => ['sometimes', 'nullable', 'string', 'max:300', $this->safeHrefRule()],
            'image' => ['sometimes', 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('catalogue.max_upload_kb', 5120)],
            'image_alt' => ['sometimes', 'nullable', 'string', 'max:160'],
            'remove_image' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function itemFields(array $validated, bool $includeAll = true): array
    {
        $fields = [];

        if (array_key_exists('product_id', $validated)) {
            $fields['product_id'] = $validated['product_id'] !== null ? (int) $validated['product_id'] : null;
        } elseif ($includeAll) {
            $fields['product_id'] = null;
        }

        if (array_key_exists('category_id', $validated)) {
            $fields['category_id'] = $validated['category_id'] !== null ? (int) $validated['category_id'] : null;
        } elseif ($includeAll) {
            $fields['category_id'] = null;
        }

        foreach (['title', 'subtitle', 'image_alt'] as $field) {
            if (array_key_exists($field, $validated)) {
                $fields[$field] = $this->nullableTrim($validated[$field]);
            } elseif ($includeAll) {
                $fields[$field] = null;
            }
        }

        if (array_key_exists('body', $validated)) {
            $fields['body'] = $this->nullableBody($validated['body']);
        } elseif ($includeAll) {
            $fields['body'] = null;
        }

        if (array_key_exists('href', $validated)) {
            $fields['href'] = ContentService::safeHref($validated['href']);
        } elseif ($includeAll) {
            $fields['href'] = null;
        }

        return $fields;
    }

    private function assertItemHasContent(array $validated, ?HomepageSectionItem $item): void
    {
        $title = array_key_exists('title', $validated)
            ? $this->nullableTrim($validated['title'])
            : $item?->title;
        $productId = array_key_exists('product_id', $validated)
            ? ($validated['product_id'] !== null ? (int) $validated['product_id'] : null)
            : $item?->product_id;
        $categoryId = array_key_exists('category_id', $validated)
            ? ($validated['category_id'] !== null ? (int) $validated['category_id'] : null)
            : $item?->category_id;

        if ($title === null && $productId === null && $categoryId === null) {
            throw ValidationException::withMessages([
                'title' => 'Add a title, or link this item to a product or category.',
            ]);
        }
    }

    private function safeHrefRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && $value !== '' && ContentService::safeHref((string) $value) === null) {
                $fail('Enter a safe link starting with /, #, http://, https://, mailto: or tel:.');
            }
        };
    }

    private function assertScheduleValid(mixed $startsAt, mixed $endsAt): void
    {
        if ($startsAt !== null && $endsAt !== null && CarbonImmutable::parse($endsAt)->lessThan(CarbonImmutable::parse($startsAt))) {
            throw ValidationException::withMessages([
                'ends_at' => 'The schedule end date must be after the start date.',
            ]);
        }
    }

    private function assertAltPresent(?string $alt): void
    {
        if (trim((string) $alt) === '') {
            throw ValidationException::withMessages([
                'image_alt' => 'Describe the image for visitors using assistive technology.',
            ]);
        }
    }

    /**
     * @return array{path: string, original_path: string, width: int, height: int}
     */
    private function storeImage(UploadedFile $file): array
    {
        try {
            return $this->images->storeUploadedFile($file, 'content/homepage');
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['image' => $exception->getMessage()]);
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function nullableBody(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
