<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Cart\CartService;
use App\Services\Content\ContentService;
use App\Services\Settings\StoreSettings;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly CartManager $carts,
        private readonly CartService $cartService,
        private readonly StoreSettings $settings,
        private readonly ContentService $content,
    ) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            ...$this->shareData($request),
        ];
    }

    /**
     * Props shared with every Inertia response, including rendered error pages.
     *
     * @return array<string, mixed>
     */
    public function shareData(Request $request): array
    {
        $user = $request->user();
        $session = $request->hasSession() ? $request->session() : null;

        $seo = $this->content->seo();
        $ga4Id = preg_match('/^G-[A-Z0-9]{4,20}$/i', $seo['ga4_id']) === 1
            ? strtoupper($seo['ga4_id'])
            : null;

        return [
            'appName' => config('app.name'),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                    'roles' => $user->getRoleNames()->values()->all(),
                    'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
                ] : null,
            ],
            'flash' => [
                'success' => $session?->get('success'),
                'error' => $session?->get('error'),
                'warning' => $session?->get('warning'),
                'info' => $session?->get('info'),
                'detail' => $session?->get('flash_detail'),
            ],
            'cart' => $session === null
                ? $this->cartService->snapshot(null)
                : $this->cartService->snapshot($this->carts->current($request)),
            'storefront' => [
                'announcement' => $this->content->announcement(),
                'contact' => $this->settings->contact(),
                'navigation' => $this->content->navigation(),
                'social' => $this->content->social(),
                'analytics' => [
                    'ga4_id' => $ga4Id,
                    'enabled' => $ga4Id !== null,
                ],
            ],
        ];
    }
}
