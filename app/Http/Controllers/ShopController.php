<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\Catalogue\CatalogueQuery;
use App\Services\Catalogue\CatalogueSeo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShopController extends Controller
{
    public function __construct(private readonly CatalogueQuery $catalogue) {}

    public function index(Request $request): Response
    {
        return $this->render($request, null);
    }

    public function category(Request $request, string $category): Response|RedirectResponse
    {
        $model = Category::query()->where('slug', $category)->first();

        if ($model === null || ! $model->is_active) {
            abort(404);
        }

        if ($model->parent_id !== null) {
            $parent = $model->parent;

            if ($parent === null || ! $parent->is_active) {
                abort(404);
            }

            return redirect()->to($model->urlPath(), 301);
        }

        return $this->render($request, $model);
    }

    public function subcategory(Request $request, string $parent, string $child): Response
    {
        $parentModel = Category::query()
            ->whereNull('parent_id')
            ->where('slug', $parent)
            ->where('is_active', true)
            ->first();

        if ($parentModel === null) {
            abort(404);
        }

        $childModel = Category::query()
            ->where('parent_id', $parentModel->id)
            ->where('slug', $child)
            ->where('is_active', true)
            ->first();

        if ($childModel === null) {
            abort(404);
        }

        return $this->render($request, $childModel);
    }

    private function render(Request $request, ?Category $category): Response
    {
        $data = $this->catalogue->run($request, $category);
        $breadcrumbs = [
            ['label' => 'Home', 'url' => '/'],
            ['label' => 'Shop', 'url' => '/shop'],
        ];

        $activeCategory = null;

        if ($category !== null) {
            $parent = $category->parent;

            if ($parent !== null) {
                $breadcrumbs[] = ['label' => $parent->name, 'url' => $parent->urlPath()];
            }

            $breadcrumbs[] = ['label' => $category->name, 'url' => $category->urlPath()];

            $activeCategory = [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'url' => $category->urlPath(),
                'description' => $category->description,
                'image' => $category->image(),
                'parent' => $parent ? ['name' => $parent->name, 'url' => $parent->urlPath()] : null,
                'children' => $category->children()->active()->get()->map(fn (Category $child): array => [
                    'name' => $child->name,
                    'url' => $child->urlPath(),
                ])->values()->all(),
            ];
        }

        if ($category !== null) {
            $items = array_map(
                fn (array $item): array => ['name' => $item['name'], 'url' => $item['url']],
                $data['products']->items(),
            );
            $seo = CatalogueSeo::category($category, $breadcrumbs, $items);

            if ($data['filters']['q'] !== '' || $data['has_active_filters']) {
                $seo['noindex'] = true;
            }
        } else {
            $seo = CatalogueSeo::shop($data['filters']['q'], $data['has_active_filters']);
        }

        return Inertia::render('Shop', [
            ...$data,
            'base_url' => $category?->urlPath() ?? '/shop',
            'active_category' => $activeCategory,
            'breadcrumbs' => $breadcrumbs,
            'seo' => $seo,
        ]);
    }
}
