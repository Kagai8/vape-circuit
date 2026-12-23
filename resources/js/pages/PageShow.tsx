import { SeoHead } from '@/components/seo-head';
import StorefrontLayout from '@/layouts/storefront-layout';
import type { SeoPayload } from '@/types/catalogue';
import { Link } from '@inertiajs/react';
import { ArrowLeft, ExternalLink, Eye } from 'lucide-react';

interface PagePayload {
    id: number;
    title: string;
    slug: string;
    summary: string | null;
    body_html: string;
    updated_at_label: string | null;
    breadcrumbs: Array<{ label: string; url: string }>;
}

interface PreviewPayload {
    title: string;
    note: string;
    back_url: string;
    back_label: string;
    live_url: string | null;
}

interface PageShowProps {
    page: PagePayload;
    seo: SeoPayload;
    preview?: PreviewPayload | null;
}

export default function PageShow({ page, seo, preview }: PageShowProps) {
    return (
        <StorefrontLayout>
            <SeoHead
                title={seo.title}
                description={seo.description}
                canonical={seo.canonical}
                image={seo.image}
                imageAlt={seo.image_alt}
                type={seo.type}
                noindex={seo.noindex}
                jsonLd={seo.json_ld}
            />

            {preview && (
                <div className="border-warning-200 sticky top-0 z-[60] flex flex-wrap items-center justify-between gap-2 border-b bg-navy-900 px-4 py-2.5 text-xs text-white">
                    <div className="flex min-w-0 items-center gap-2">
                        <span className="bg-warning-400/20 text-warning-200 inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 font-semibold">
                            <Eye aria-hidden="true" className="size-3.5" />
                            {preview.title}
                        </span>
                        <span className="truncate text-white/75">
                            {preview.note}
                        </span>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        {preview.live_url && (
                            <Link
                                href={preview.live_url}
                                target="_blank"
                                className="inline-flex items-center gap-1 font-semibold text-white hover:underline"
                            >
                                Open live page
                                <ExternalLink
                                    aria-hidden="true"
                                    className="size-3.5"
                                />
                            </Link>
                        )}
                        <Link
                            href={preview.back_url}
                            className="inline-flex items-center rounded-full bg-white px-3 py-1.5 font-semibold text-navy-900 hover:bg-white/85"
                        >
                            {preview.back_label}
                        </Link>
                    </div>
                </div>
            )}

            <section className="vc-page vc-surface" id="top">
                <div className="vc-wrap vc-page-inner">
                    <nav aria-label="Breadcrumb" className="vc-cat-crumbs">
                        {page.breadcrumbs.map((crumb, index) => (
                            <span key={`${crumb.url}-${index}`}>
                                {index > 0 && (
                                    <span aria-hidden="true"> / </span>
                                )}
                                {index === page.breadcrumbs.length - 1 ? (
                                    <span aria-current="page">
                                        {crumb.label}
                                    </span>
                                ) : (
                                    <Link href={crumb.url}>{crumb.label}</Link>
                                )}
                            </span>
                        ))}
                    </nav>

                    <header className="vc-page-head">
                        <p className="vc-mono">Vape Circuit</p>
                        <h1>{page.title}</h1>
                        {page.summary && (
                            <p className="vc-cart-head-sub">{page.summary}</p>
                        )}
                        {page.updated_at_label && (
                            <p className="vc-page-updated">
                                Last updated {page.updated_at_label}
                            </p>
                        )}
                    </header>

                    {page.body_html ? (
                        <div
                            className="vc-prose vc-page-body"
                            dangerouslySetInnerHTML={{
                                __html: page.body_html,
                            }}
                        />
                    ) : (
                        <p className="vc-page-empty">
                            This page has no content yet.
                        </p>
                    )}

                    <div className="vc-page-foot">
                        <Link href="/" className="vc-arrow">
                            <ArrowLeft aria-hidden="true" className="size-4" />
                            Back to home
                        </Link>
                        <Link href="/shop" className="vc-arrow">
                            Browse the shop →
                        </Link>
                    </div>
                </div>
            </section>
        </StorefrontLayout>
    );
}
