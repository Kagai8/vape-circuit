import type { SharedPageProps } from '@/types';
import { Head, usePage } from '@inertiajs/react';

const DEFAULT_DESCRIPTION = 'Premium vapes, pods and e-liquids, delivered.';
const DEFAULT_IMAGE = '/og-default.png';

export interface SeoHeadProps {
    title?: string;
    description?: string;
    canonical?: string;
    image?: string;
    imageAlt?: string;
    type?: 'website' | 'article' | 'product';
    noindex?: boolean;
    jsonLd?: Record<string, unknown> | Array<Record<string, unknown>>;
}

function absoluteUrl(pathOrUrl: string, origin: string): string {
    if (/^https?:\/\//i.test(pathOrUrl)) {
        return pathOrUrl;
    }

    return `${origin}${pathOrUrl.startsWith('/') ? '' : '/'}${pathOrUrl}`;
}

export function SeoHead({
    title,
    description = DEFAULT_DESCRIPTION,
    canonical,
    image = DEFAULT_IMAGE,
    imageAlt = 'Vape Circuit — premium vapes, pods and e-liquids, delivered.',
    type = 'website',
    noindex = false,
    jsonLd,
}: SeoHeadProps) {
    const { props, url } = usePage<SharedPageProps>();
    const appName = props.appName || 'Vape Circuit';
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    const fullTitle = title
        ? title.toLowerCase().includes(appName.toLowerCase())
            ? title
            : `${title} - ${appName}`
        : appName;
    const currentUrl = canonical ?? absoluteUrl(url.split('?')[0], origin);
    const imageUrl = absoluteUrl(image, origin);
    const jsonLdItems = jsonLd
        ? Array.isArray(jsonLd)
            ? jsonLd
            : [jsonLd]
        : [];

    return (
        <Head title={title ?? ''}>
            <meta key="description" name="description" content={description} />
            <meta
                key="robots"
                name="robots"
                content={noindex ? 'noindex, nofollow' : 'index, follow'}
            />
            <link key="canonical" rel="canonical" href={currentUrl} />

            <meta key="og:type" property="og:type" content={type} />
            <meta
                key="og:site_name"
                property="og:site_name"
                content={appName}
            />
            <meta key="og:title" property="og:title" content={fullTitle} />
            <meta
                key="og:description"
                property="og:description"
                content={description}
            />
            <meta key="og:url" property="og:url" content={currentUrl} />
            <meta key="og:image" property="og:image" content={imageUrl} />
            <meta
                key="og:image:width"
                property="og:image:width"
                content="1200"
            />
            <meta
                key="og:image:height"
                property="og:image:height"
                content="630"
            />
            <meta
                key="og:image:alt"
                property="og:image:alt"
                content={imageAlt}
            />
            <meta key="og:locale" property="og:locale" content="en_KE" />

            <meta
                key="twitter:card"
                name="twitter:card"
                content="summary_large_image"
            />
            <meta
                key="twitter:title"
                name="twitter:title"
                content={fullTitle}
            />
            <meta
                key="twitter:description"
                name="twitter:description"
                content={description}
            />
            <meta key="twitter:image" name="twitter:image" content={imageUrl} />
            <meta
                key="twitter:image:alt"
                name="twitter:image:alt"
                content={imageAlt}
            />

            {jsonLdItems.map((item, index) => (
                <script
                    key={`jsonld-${index}`}
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{
                        __html: JSON.stringify(item).replace(/</g, '\\u003c'),
                    }}
                />
            ))}
        </Head>
    );
}
