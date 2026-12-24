<?php

namespace App\Services\Catalogue;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Settings\StoreSettings;
use Illuminate\Support\Str;

final class CatalogueSeo
{
    /**
     * @param  list<array{label: string, url: string}>  $breadcrumbs
     * @return array<string, mixed>
     */
    public static function product(Product $product, array $breadcrumbs): array
    {
        $canonical = self::absolute($product->urlPath());
        $primaryImage = $product->images->first();
        $description = $product->meta_description
            ?: ($product->short_description ?: Str::limit(trim(strip_tags((string) $product->description)), 155));
        $description = $description !== '' ? $description : 'Vape Circuit product.';

        $activeVariants = $product->variants->where('is_active', true)->values();
        $defaultVariant = $activeVariants->first() ?? $product->variants->first();
        $images = $product->images
            ->map(fn ($image): string => self::absolute($image->payload()['jpeg']))
            ->values()
            ->all();

        $productLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => $description,
            'sku' => $defaultVariant?->sku,
            'url' => $canonical,
            'image' => $images !== [] ? $images : [self::absolute('/og-default.png')],
            'brand' => [
                '@type' => 'Brand',
                'name' => $product->attributeValue('brand') ?: 'Vape Circuit',
            ],
            'category' => $product->category?->name,
            'offers' => $activeVariants->map(function (ProductVariant $variant) use ($canonical): array {
                return [
                    '@type' => 'Offer',
                    'url' => $canonical,
                    'priceCurrency' => 'KES',
                    'price' => number_format((float) $variant->price, 2, '.', ''),
                    'availability' => $variant->stock > 0
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                    'itemCondition' => 'https://schema.org/NewCondition',
                    'sku' => $variant->sku,
                    'name' => $variant->name,
                ];
            })->values()->all(),
        ], fn ($value) => $value !== null && $value !== []);

        return [
            'title' => $product->meta_title ?: $product->name,
            'description' => $description,
            'canonical' => $canonical,
            'image' => $primaryImage ? $primaryImage->payload()['jpeg'] : '/og-default.png',
            'image_alt' => $primaryImage?->alt_text ?: $product->name,
            'type' => 'product',
            'noindex' => ! $product->isPublished(),
            'json_ld' => [$productLd, self::breadcrumbLd($breadcrumbs)],
        ];
    }

    /**
     * @param  list<array{label: string, url: string}>  $breadcrumbs
     * @param  list<array{name: string, url: string}>  $productsOnPage
     * @return array<string, mixed>
     */
    public static function category(Category $category, array $breadcrumbs, array $productsOnPage = []): array
    {
        $canonical = self::absolute($category->urlPath());
        $image = $category->image();
        $description = $category->meta_description
            ?: ($category->description ?: "Shop {$category->name} at Vape Circuit in Nairobi — genuine vapes, pods and e-liquids with guest checkout.");
        $description = Str::limit(trim(strip_tags($description)), 160);
        $parent = $category->parent;
        $title = $category->meta_title ?: ($parent ? "{$category->name} in {$parent->name}" : $category->name);

        $jsonLd = [self::breadcrumbLd($breadcrumbs)];

        if ($productsOnPage !== []) {
            $jsonLd[] = [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $category->name,
                'url' => $canonical,
                'description' => $description,
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'numberOfItems' => count($productsOnPage),
                    'itemListElement' => array_map(fn (array $item, int $index): array => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'url' => self::absolute($item['url']),
                        'name' => $item['name'],
                    ], $productsOnPage, array_keys($productsOnPage)),
                ],
            ];
        }

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'image' => $image ? $image['jpeg'] : '/og-default.png',
            'image_alt' => $image['alt'] ?? $category->name,
            'type' => 'website',
            'noindex' => false,
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function shop(?string $q, bool $hasActiveFilters): array
    {
        $canonical = self::absolute('/shop');
        $title = $q !== '' ? "Search results for “{$q}”" : 'Shop vapes, pods and e-liquids';
        $description = $q !== ''
            ? "Search results for “{$q}” across the Vape Circuit shelf — devices, e-liquids, starter kits and accessories."
            : 'Browse the full Vape Circuit shelf — devices, e-liquids, starter kits and accessories. Filter by category, brand, flavour, price and stock. Guest checkout, no account needed.';

        return [
            'title' => $title,
            'description' => Str::limit($description, 160),
            'canonical' => $canonical,
            'image' => '/og-default.png',
            'image_alt' => 'Vape Circuit catalogue',
            'type' => 'website',
            'noindex' => $hasActiveFilters,
            'json_ld' => [self::breadcrumbLd([
                ['label' => 'Home', 'url' => '/'],
                ['label' => 'Shop', 'url' => '/shop'],
            ])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function home(): array
    {
        $settings = app(StoreSettings::class);
        $seo = $settings->seo();
        $description = $seo['description'] ?: 'Premium vapes, pods and e-liquids, delivered across Nairobi. Guest checkout, pickup available, real help.';

        return [
            'title' => $seo['title'] ?: 'Find your next everyday vape',
            'description' => Str::limit($description, 160),
            'canonical' => self::absolute('/'),
            'image' => '/og-default.png',
            'image_alt' => 'Vape Circuit — vapes, pods and e-liquids in Nairobi',
            'type' => 'website',
            'noindex' => false,
            'json_ld' => [
                self::organizationLd(),
                self::storeLd(),
                self::websiteLd(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function organizationLd(): array
    {
        $settings = app(StoreSettings::class);
        $contact = $settings->contact();
        $pickup = $settings->pickup();
        $email = trim($contact['email']);

        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            '@id' => self::absolute('/#organization'),
            'name' => 'Vape Circuit',
            'url' => self::absolute('/'),
            'logo' => self::absolute('/icon-512.png'),
            'email' => $email !== '' ? $email : null,
            'telephone' => trim($pickup['phone']) !== '' ? trim($pickup['phone']) : null,
        ], fn ($value) => $value !== null && $value !== '');

        if ($email !== '' || trim($pickup['phone']) !== '') {
            $data['contactPoint'] = array_filter([
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'email' => $email !== '' ? $email : null,
                'telephone' => trim($pickup['phone']) !== '' ? trim($pickup['phone']) : null,
                'areaServed' => 'KE',
                'availableLanguage' => ['English', 'Swahili'],
            ], fn ($value) => $value !== null && $value !== '');
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function storeLd(): array
    {
        $settings = app(StoreSettings::class);
        $contact = $settings->contact();
        $pickup = $settings->pickup();
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => implode(', ', array_filter([
                trim($pickup['building']),
                trim($pickup['address']),
                trim($pickup['area']),
            ], static fn (string $part): bool => $part !== '')) ?: null,
            'addressLocality' => trim($pickup['city']) !== '' ? trim($pickup['city']) : 'Nairobi',
            'addressCountry' => 'KE',
        ], fn ($value) => $value !== null && $value !== '');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Store',
            '@id' => self::absolute('/#store'),
            'name' => $pickup['name'] !== '' ? $pickup['name'] : 'Vape Circuit',
            'url' => self::absolute('/'),
            'image' => self::absolute('/og-default.png'),
            'telephone' => trim($pickup['phone']) !== '' ? trim($pickup['phone']) : null,
            'email' => trim($contact['email']) !== '' ? trim($contact['email']) : null,
            'priceRange' => 'KES',
            'currenciesAccepted' => 'KES',
            'address' => $address,
            'parentOrganization' => ['@id' => self::absolute('/#organization')],
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @return array<string, mixed>
     */
    public static function websiteLd(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => self::absolute('/#website'),
            'name' => 'Vape Circuit',
            'url' => self::absolute('/'),
            'inLanguage' => 'en-KE',
            'publisher' => ['@id' => self::absolute('/#organization')],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => self::absolute('/shop').'?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * @param  list<array{label: string, url: string}>  $breadcrumbs
     * @return array<string, mixed>
     */
    public static function page(Page $page, array $breadcrumbs): array
    {
        $description = trim($page->metaDescription());

        return [
            'title' => $page->metaTitle(),
            'description' => Str::limit($description !== '' ? $description : "{$page->title} — Vape Circuit.", 160),
            'canonical' => self::absolute($page->urlPath()),
            'image' => '/og-default.png',
            'image_alt' => $page->title,
            'type' => 'article',
            'noindex' => ! $page->isPublished(),
            'json_ld' => [self::breadcrumbLd($breadcrumbs)],
        ];
    }

    /**
     * @param  list<array{label: string, url: string}>  $breadcrumbs
     * @return array<string, mixed>
     */
    public static function contactPage(array $breadcrumbs): array
    {
        $contact = app(StoreSettings::class)->contact();
        $description = 'Contact Vape Circuit in Nairobi — ask about products, orders or pickup. '
            .($contact['email'] ? "Email {$contact['email']} or use the contact form." : 'Use the contact form and we will reply.');

        return [
            'title' => 'Contact us',
            'description' => Str::limit($description, 160),
            'canonical' => self::absolute('/contact'),
            'image' => '/og-default.png',
            'image_alt' => 'Contact Vape Circuit',
            'type' => 'website',
            'noindex' => false,
            'json_ld' => [
                self::breadcrumbLd($breadcrumbs),
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'ContactPage',
                    'name' => 'Contact Vape Circuit',
                    'url' => self::absolute('/contact'),
                ],
            ],
        ];
    }

    /**
     * @param  list<array{label: string, url: string}>  $breadcrumbs
     * @return array<string, mixed>
     */
    public static function breadcrumbLd(array $breadcrumbs): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $crumb, int $index): array => [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['label'],
                'item' => self::absolute($crumb['url']),
            ], $breadcrumbs, array_keys($breadcrumbs)),
        ];
    }

    public static function absolute(string $pathOrUrl): string
    {
        if (preg_match('/^https?:\/\//i', $pathOrUrl) === 1) {
            return $pathOrUrl;
        }

        return rtrim(url('/'), '/').'/'.ltrim($pathOrUrl, '/');
    }

    /**
     * @return array<string, string>
     */
    public static function attributeLabel(Attribute $attribute): string
    {
        return $attribute->unit ? "{$attribute->name} ({$attribute->unit})" : $attribute->name;
    }
}
