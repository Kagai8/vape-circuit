import { SeoHead } from '@/components/seo-head';
import StorefrontLayout from '@/layouts/storefront-layout';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, Map, Package, ShoppingBag } from 'lucide-react';

interface SitemapEntry {
    name: string;
    url: string;
    parent?: string | null;
}

interface SitemapProps {
    categories: SitemapEntry[];
    products: SitemapEntry[];
    pages: SitemapEntry[];
}

export default function Sitemap({ categories, products, pages }: SitemapProps) {
    return (
        <StorefrontLayout>
            <SeoHead
                title="Sitemap — Vape Circuit"
                description="Browse every page on Vape Circuit: shop categories, products, store information and your account."
                canonical="/sitemap"
            />
            <section className="vc-page vc-surface" id="top">
                <div className="vc-shell">
                    <div className="vc-page-head">
                        <span className="vc-mono">Sitemap</span>
                        <h1>Every page, in one place</h1>
                        <p>
                            Find products, shop categories and store pages
                            quickly. {products.length} products and{' '}
                            {categories.length} categories are listed below.
                        </p>
                    </div>

                    <div className="vc-sitemap-grid">
                        <div className="vc-sitemap-card">
                            <h2>
                                <Map aria-hidden="true" className="size-4" />
                                Shop categories
                            </h2>
                            {categories.length === 0 ? (
                                <p className="vc-sitemap-empty">
                                    No categories published yet.
                                </p>
                            ) : (
                                <ul>
                                    {categories.map((category) => (
                                        <li key={category.url}>
                                            <Link href={category.url}>
                                                <span>
                                                    {category.name}
                                                    {category.parent && (
                                                        <small>
                                                            in {category.parent}
                                                        </small>
                                                    )}
                                                </span>
                                                <ArrowUpRight
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>

                        <div className="vc-sitemap-card">
                            <h2>
                                <ShoppingBag
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                Products
                            </h2>
                            {products.length === 0 ? (
                                <p className="vc-sitemap-empty">
                                    No products published yet.
                                </p>
                            ) : (
                                <ul className="vc-sitemap-products">
                                    {products.map((product) => (
                                        <li key={product.url}>
                                            <Link href={product.url}>
                                                <span>{product.name}</span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>

                        <div className="vc-sitemap-card">
                            <h2>
                                <Package aria-hidden="true" className="size-4" />
                                Store pages
                            </h2>
                            <ul>
                                <li>
                                    <Link href="/">
                                        <span>Home</span>
                                    </Link>
                                </li>
                                <li>
                                    <Link href="/shop">
                                        <span>Shop all products</span>
                                    </Link>
                                </li>
                                <li>
                                    <Link href="/contact">
                                        <span>Contact us</span>
                                    </Link>
                                </li>
                                <li>
                                    <Link href="/track">
                                        <span>Track an order</span>
                                    </Link>
                                </li>
                                <li>
                                    <Link href="/cart">
                                        <span>Your cart</span>
                                    </Link>
                                </li>
                                {pages.map((page) => (
                                    <li key={page.url}>
                                        <Link href={page.url}>
                                            <span>{page.name}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                </div>
            </section>
        </StorefrontLayout>
    );
}
