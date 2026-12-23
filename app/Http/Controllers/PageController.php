<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Redirect;
use App\Services\Catalogue\CatalogueSeo;
use App\Services\Content\ContentService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    public function show(string $slug): Response|RedirectResponse
    {
        $page = Page::query()->published()->where('slug', $slug)->first();

        if ($page === null) {
            $redirect = Redirect::query()->where('old_path', "/pages/{$slug}")->first();

            if ($redirect !== null) {
                return redirect()->to($redirect->new_path, $redirect->status_code ?: 301);
            }

            abort(404);
        }

        $breadcrumbs = [
            ['label' => 'Home', 'url' => '/'],
            ['label' => $page->title, 'url' => $page->urlPath()],
        ];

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
            'seo' => CatalogueSeo::page($page, $breadcrumbs),
        ]);
    }
}
