<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Services\Catalogue\CatalogueSeo;
use App\Services\Content\ContentService;
use App\Support\TablePagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));

        $pages = Page::query()
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($inner) use ($q): void {
                    $inner->where('title', 'ilike', "%{$q}%")
                        ->orWhere('slug', 'ilike', "%{$q}%");
                });
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(TablePagination::resolve($request))
            ->withQueryString()
            ->through(fn (Page $page): array => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'url' => $page->urlPath(),
                'is_published' => $page->is_published,
                'is_live' => $page->isPublished(),
                'show_in_header' => $page->show_in_header,
                'show_in_footer' => $page->show_in_footer,
                'published_at_label' => $page->published_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'updated_at_label' => $page->updated_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y, g:ia'),
                'edit_url' => route('admin.content.pages.edit', ['page' => $page]),
            ]);

        return Inertia::render('admin/content/pages/index', [
            'pages' => $pages,
            'filters' => ['q' => $q],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/content/pages/form', [
            'page' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $slug = $this->uniqueSlug($validated['slug'] ?? null, $validated['title']);

        $page = Page::query()->create([
            'title' => trim($validated['title']),
            'slug' => $slug,
            'summary' => $this->nullableTrim($validated['summary'] ?? null),
            'body' => (string) ($validated['body'] ?? ''),
            'meta_title' => $this->nullableTrim($validated['meta_title'] ?? null),
            'meta_description' => $this->nullableTrim($validated['meta_description'] ?? null),
            'is_published' => $request->boolean('is_published'),
            'show_in_header' => $request->boolean('show_in_header'),
            'show_in_footer' => $request->boolean('show_in_footer'),
            'published_at' => $validated['published_at'] ?? null,
        ]);

        return redirect()
            ->route('admin.content.pages.edit', ['page' => $page])
            ->with('success', "Page “{$page->title}” saved.");
    }

    public function edit(Page $page): Response
    {
        return Inertia::render('admin/content/pages/form', [
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'summary' => $page->summary,
                'body' => $page->body,
                'meta_title' => $page->meta_title,
                'meta_description' => $page->meta_description,
                'is_published' => $page->is_published,
                'show_in_header' => $page->show_in_header,
                'show_in_footer' => $page->show_in_footer,
                'published_at' => $page->published_at?->format('Y-m-d\TH:i'),
                'url' => $page->urlPath(),
                'is_live' => $page->isPublished(),
            ],
        ]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $validated = $this->validated($request, $page);
        $slug = $this->uniqueSlug($validated['slug'] ?? null, $validated['title'], $page->id);

        $page->fill([
            'title' => trim($validated['title']),
            'slug' => $slug,
            'summary' => $this->nullableTrim($validated['summary'] ?? null),
            'body' => (string) ($validated['body'] ?? ''),
            'meta_title' => $this->nullableTrim($validated['meta_title'] ?? null),
            'meta_description' => $this->nullableTrim($validated['meta_description'] ?? null),
            'is_published' => $request->boolean('is_published'),
            'show_in_header' => $request->boolean('show_in_header'),
            'show_in_footer' => $request->boolean('show_in_footer'),
            'published_at' => $validated['published_at'] ?? null,
        ]);
        $page->save();

        return redirect()
            ->route('admin.content.pages.edit', ['page' => $page])
            ->with('success', "Page “{$page->title}” updated.");
    }

    public function preview(Page $page): Response
    {
        $breadcrumbs = [
            ['label' => 'Home', 'url' => '/'],
            ['label' => $page->title, 'url' => $page->urlPath()],
        ];

        $seo = CatalogueSeo::page($page, $breadcrumbs);
        $seo['noindex'] = true;

        return Inertia::render('PageShow', [
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'summary' => $page->summary,
                'body_html' => ContentService::sanitizeMarkdown($page->body),
                'updated_at_label' => $page->updated_at
                    ?->timezone(config('app.timezone'))
                    ->format('j M Y'),
                'breadcrumbs' => $breadcrumbs,
            ],
            'seo' => $seo,
            'preview' => [
                'title' => 'Page preview',
                'note' => $page->isPublished()
                    ? 'This is the saved live version of the page.'
                    : 'This page is not live yet — only signed-in admins can see this preview.',
                'back_url' => route('admin.content.pages.edit', ['page' => $page]),
                'back_label' => 'Back to page editor',
                'live_url' => $page->isPublished() ? $page->urlPath() : null,
            ],
        ]);
    }

    public function destroy(Page $page): RedirectResponse
    {
        $title = $page->title;
        $page->delete();

        return redirect()
            ->route('admin.content.pages.index')
            ->with('success', "Page “{$title}” deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Page $page = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('pages', 'slug')->ignore($page?->id),
            ],
            'summary' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:100000'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'is_published' => ['sometimes', 'boolean'],
            'show_in_header' => ['sometimes', 'boolean'],
            'show_in_footer' => ['sometimes', 'boolean'],
            'published_at' => ['nullable', 'date'],
        ], [
            'slug.regex' => 'Use lowercase letters, numbers and hyphens only, e.g. about-us.',
        ]);
    }

    private function uniqueSlug(?string $slug, string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug(trim((string) ($slug ?: $title))) ?: 'page';
        $candidate = $base;
        $suffix = 2;

        while (Page::query()
            ->where('slug', $candidate)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    private function nullableTrim(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
