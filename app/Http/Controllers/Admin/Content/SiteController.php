<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Services\Content\ContentService;
use App\Services\Settings\StoreSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    public function __construct(private readonly StoreSettings $settings) {}

    public function navigation(): Response
    {
        $announcement = $this->settings->announcement();
        $social = $this->settings->social();

        return Inertia::render('admin/content/navigation', [
            'header' => $this->settings->navigationLinks('header'),
            'footer' => $this->settings->navigationLinks('footer'),
            'announcement' => [
                'active' => $announcement['active'],
                'text' => $announcement['text'],
                'href' => $announcement['href'],
            ],
            'social' => $social,
            'socialNetworks' => [
                'instagram' => 'Instagram',
                'facebook' => 'Facebook',
                'tiktok' => 'TikTok',
                'x' => 'X',
                'youtube' => 'YouTube',
            ],
        ]);
    }

    public function updateNavigation(Request $request): RedirectResponse
    {
        $safeRule = $this->safeHrefRule();

        $validated = $request->validate([
            'header' => ['sometimes', 'array', 'max:20'],
            'header.*.label' => ['required', 'string', 'max:80'],
            'header.*.href' => ['required', 'string', 'max:300', $safeRule],
            'header.*.visible' => ['sometimes', 'boolean'],
            'footer' => ['sometimes', 'array', 'max:20'],
            'footer.*.label' => ['required', 'string', 'max:80'],
            'footer.*.href' => ['required', 'string', 'max:300', $safeRule],
            'footer.*.visible' => ['sometimes', 'boolean'],
            'announcement' => ['sometimes', 'array'],
            'announcement.active' => ['sometimes', 'boolean'],
            'announcement.text' => ['sometimes', 'nullable', 'string', 'max:280'],
            'announcement.href' => ['sometimes', 'nullable', 'string', 'max:300', $safeRule],
            'social' => ['sometimes', 'array'],
            'social.*' => ['nullable', 'string', 'max:300', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && $value !== '' && preg_match('/^https?:\/\//i', (string) $value) !== 1) {
                    $fail('Enter a full link starting with https://.');
                }
            }],
        ], [
            'header.*.label.required' => 'Every header link needs a label.',
            'header.*.href.required' => 'Every header link needs a destination.',
            'footer.*.label.required' => 'Every footer link needs a label.',
            'footer.*.href.required' => 'Every footer link needs a destination.',
        ]);

        $updates = [];

        foreach (['header', 'footer'] as $location) {
            if (array_key_exists($location, $validated)) {
                $updates["navigation.{$location}"] = collect($validated[$location])
                    ->map(fn (array $link): array => [
                        'label' => trim((string) $link['label']),
                        'href' => trim((string) $link['href']),
                        'visible' => array_key_exists('visible', $link) ? (bool) $link['visible'] : true,
                    ])
                    ->values()
                    ->all();
            }
        }

        if (array_key_exists('announcement', $validated)) {
            $announcement = $validated['announcement'];
            $text = trim((string) ($announcement['text'] ?? ''));
            $active = (bool) ($announcement['active'] ?? false) && $text !== '';

            if (($announcement['active'] ?? false) && $text === '') {
                return back()->withErrors(['announcement.text' => 'Add announcement text before turning it on.']);
            }

            $updates['announcement.active'] = $active;
            $updates['announcement.text'] = $text;
            $updates['announcement.href'] = ContentService::safeHref($announcement['href'] ?? null);
        }

        if (array_key_exists('social', $validated)) {
            foreach (array_keys($this->settings->social()) as $network) {
                if (array_key_exists($network, $validated['social'])) {
                    $value = trim((string) ($validated['social'][$network] ?? ''));
                    $updates["social.{$network}"] = $value !== '' ? $value : null;
                }
            }
        }

        if ($updates !== []) {
            $this->settings->setMany($updates);
        }

        return redirect()
            ->route('admin.content.navigation')
            ->with('success', 'Navigation and site settings saved.');
    }

    public function seo(): Response
    {
        $seo = $this->settings->seo();

        return Inertia::render('admin/content/seo', [
            'seo' => $seo,
        ]);
    }

    public function updateSeo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'meta_title' => ['required', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'ga4_id' => ['nullable', 'string', 'max:40', 'regex:/^G-[A-Za-z0-9]{4,20}$/'],
            'gsc_verification' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+$/'],
        ], [
            'meta_title.required' => 'Add a homepage meta title.',
            'ga4_id.regex' => 'Use the GA4 Measurement ID format, e.g. G-ABC123XYZ4.',
            'gsc_verification.regex' => 'Paste only the verification content value (letters, numbers, hyphens or underscores).',
        ]);

        $ga4 = trim((string) ($validated['ga4_id'] ?? ''));
        $gsc = trim((string) ($validated['gsc_verification'] ?? ''));

        $this->settings->setMany([
            'seo.meta_title' => trim($validated['meta_title']),
            'seo.meta_description' => trim((string) ($validated['meta_description'] ?? '')),
            'seo.ga4_id' => $ga4 !== '' ? strtoupper($ga4) : '',
            'seo.gsc_verification' => $gsc,
        ]);

        return redirect()
            ->route('admin.content.seo')
            ->with('success', 'SEO and analytics settings saved.');
    }

    private function safeHrefRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && $value !== '' && ContentService::safeHref((string) $value) === null) {
                $fail('Enter a safe link starting with /, #, http://, https://, mailto: or tel:.');
            }
        };
    }
}
