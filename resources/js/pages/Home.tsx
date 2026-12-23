import { SeoHead } from '@/components/seo-head';
import { ContentImage } from '@/components/storefront/content-image';
import StorefrontLayout from '@/layouts/storefront-layout';
import type { SharedPageProps } from '@/types';
import type { SeoPayload } from '@/types/catalogue';
import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ExternalLink, Eye } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { useRef } from 'react';

interface HomeSectionItem {
    id: number;
    title: string | null;
    subtitle: string | null;
    body: string | null;
    body_html: string;
    href: string | null;
    image: string | null;
    image_webp?: string | null;
    image_srcset?: string | null;
    image_webp_srcset?: string | null;
    image_width?: number | null;
    image_height?: number | null;
    image_alt: string | null;
    tag: string | null;
    price: string | null;
}

interface HomeSection {
    id: number;
    type:
        | 'hero'
        | 'featured_categories'
        | 'featured_products'
        | 'promotion'
        | 'rich_text'
        | 'trust_strip'
        | string;
    type_label: string;
    title: string | null;
    subtitle: string | null;
    body: string | null;
    body_html: string;
    image: string | null;
    image_webp?: string | null;
    image_srcset?: string | null;
    image_webp_srcset?: string | null;
    image_width?: number | null;
    image_height?: number | null;
    image_alt: string | null;
    cta_label: string | null;
    cta_href: string | null;
    secondary_label: string | null;
    secondary_href: string | null;
    note: string | null;
    highlight: string | null;
    limit: number;
    is_active?: boolean;
    is_live?: boolean;
    starts_at_label?: string | null;
    ends_at_label?: string | null;
    items: HomeSectionItem[];
}

interface HomePreviewPayload {
    title: string;
    note: string;
    back_url: string;
    back_label: string;
    live_url: string | null;
}

interface HomeProps {
    brand: {
        name: string;
        tagline: string;
    };
    featured?: FeaturedProduct[];
    sections?: HomeSection[];
    seo?: SeoPayload;
    preview?: HomePreviewPayload | null;
}

interface FeaturedProduct {
    name: string;
    tag: string;
    price: string;
    subtitle: string;
    image: string;
    image_webp?: string | null;
    image_srcset?: string | null;
    image_webp_srcset?: string | null;
    image_width?: number | null;
    image_height?: number | null;
    imageAlt?: string;
    href?: string;
}

interface HeroTile {
    img: string;
    left: number;
    top: number;
    w: number;
    ar: string;
    r: number;
    o: number;
    dx: number;
    dy: number;
    spin: number;
    dur: number;
    delay: number;
    blur: number;
    keep?: boolean;
    faint?: boolean;
}

type TileStyle = CSSProperties & {
    '--w': string;
    '--ar': string;
    '--r': string;
    '--o': number;
    '--dx': string;
    '--dy': string;
    '--spin': string;
    '--dur': string;
    '--delay': string;
    '--blur': string;
};

const heroTiles: HeroTile[] = [
    {
        img: 'by-rda',
        left: 6.5,
        top: 17,
        w: 126,
        ar: '4 / 3',
        r: -13,
        o: 0.96,
        dx: 16,
        dy: 10,
        spin: 2.5,
        dur: 25,
        delay: -4,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-zippo2',
        left: 14,
        top: 18,
        w: 108,
        ar: '3 / 4',
        r: 12,
        o: 0.96,
        dx: 12,
        dy: 9,
        spin: -2,
        dur: 22,
        delay: -9,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-monkey',
        left: 24.5,
        top: 19,
        w: 94,
        ar: '1 / 1',
        r: -18,
        o: 0.92,
        dx: 14,
        dy: 8,
        spin: 3,
        dur: 28,
        delay: -14,
        blur: 0,
    },
    {
        img: 'by-product2',
        left: 33,
        top: 17,
        w: 84,
        ar: '3 / 4',
        r: 9,
        o: 0.4,
        dx: 10,
        dy: 8,
        spin: -2,
        dur: 24,
        delay: -2,
        blur: 0.6,
        faint: true,
    },
    {
        img: 'cc0-4',
        left: 44,
        top: 15.5,
        w: 72,
        ar: '1 / 1',
        r: -7,
        o: 0.22,
        dx: 10,
        dy: 6,
        spin: 2,
        dur: 30,
        delay: -11,
        blur: 1,
        faint: true,
    },
    {
        img: 'by-product1',
        left: 56,
        top: 17,
        w: 92,
        ar: '3 / 4',
        r: 14,
        o: 0.95,
        dx: 12,
        dy: 9,
        spin: -2.5,
        dur: 26,
        delay: -16,
        blur: 0,
    },
    {
        img: 'by-product3',
        left: 66,
        top: 19,
        w: 86,
        ar: '4 / 3',
        r: -11,
        o: 0.45,
        dx: 12,
        dy: 8,
        spin: 2,
        dur: 23,
        delay: -6,
        blur: 0.5,
        faint: true,
    },
    {
        img: 'cc0-5',
        left: 75,
        top: 18.5,
        w: 110,
        ar: '3 / 4',
        r: 10,
        o: 0.96,
        dx: 12,
        dy: 9,
        spin: -2,
        dur: 27,
        delay: -19,
        blur: 0,
        keep: true,
    },
    {
        img: 'cc0-3',
        left: 84,
        top: 20,
        w: 104,
        ar: '4 / 3',
        r: -16,
        o: 0.97,
        dx: 14,
        dy: 10,
        spin: 2.5,
        dur: 21,
        delay: -8,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-zippo1',
        left: 93,
        top: 18.5,
        w: 112,
        ar: '3 / 4',
        r: 13,
        o: 0.95,
        dx: 12,
        dy: 10,
        spin: -2.5,
        dur: 24,
        delay: -12,
        blur: 0,
        keep: true,
    },
    {
        img: 'cc0-6',
        left: 4,
        top: 39,
        w: 120,
        ar: '4 / 3',
        r: 8,
        o: 0.96,
        dx: 14,
        dy: 10,
        spin: 2,
        dur: 26,
        delay: -5,
        blur: 0,
        keep: true,
    },
    {
        img: 'pdm-1',
        left: 13,
        top: 34,
        w: 108,
        ar: '3 / 4',
        r: -14,
        o: 0.97,
        dx: 12,
        dy: 9,
        spin: -2.5,
        dur: 23,
        delay: -15,
        blur: 0,
    },
    {
        img: 'by-woman3',
        left: 7,
        top: 58,
        w: 98,
        ar: '1 / 1',
        r: 17,
        o: 0.92,
        dx: 12,
        dy: 9,
        spin: 2.5,
        dur: 29,
        delay: -3,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-rda',
        left: 17,
        top: 70,
        w: 98,
        ar: '3 / 4',
        r: -9,
        o: 0.5,
        dx: 10,
        dy: 8,
        spin: -2,
        dur: 27,
        delay: -10,
        blur: 0.5,
        faint: true,
    },
    {
        img: 'by-woman1',
        left: 5,
        top: 79,
        w: 122,
        ar: '4 / 3',
        r: 5,
        o: 0.96,
        dx: 14,
        dy: 10,
        spin: -2,
        dur: 25,
        delay: -17,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-product5',
        left: 87,
        top: 37,
        w: 100,
        ar: '3 / 4',
        r: 15,
        o: 0.95,
        dx: 12,
        dy: 9,
        spin: 2.5,
        dur: 24,
        delay: -7,
        blur: 0,
    },
    {
        img: 'by-zippo2',
        left: 79,
        top: 44,
        w: 90,
        ar: '1 / 1',
        r: -10,
        o: 0.52,
        dx: 10,
        dy: 8,
        spin: -2,
        dur: 28,
        delay: -13,
        blur: 0.5,
        faint: true,
    },
    {
        img: 'cc0-4',
        left: 92,
        top: 57,
        w: 112,
        ar: '4 / 3',
        r: -15,
        o: 0.97,
        dx: 14,
        dy: 10,
        spin: 2.5,
        dur: 22,
        delay: -1,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-woman2',
        left: 84,
        top: 70,
        w: 98,
        ar: '3 / 4',
        r: 12,
        o: 0.93,
        dx: 12,
        dy: 9,
        spin: -2,
        dur: 26,
        delay: -18,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-equipment',
        left: 94,
        top: 79,
        w: 116,
        ar: '4 / 3',
        r: -6,
        o: 0.95,
        dx: 14,
        dy: 10,
        spin: 2,
        dur: 24,
        delay: -9,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-product3',
        left: 27,
        top: 86,
        w: 110,
        ar: '4 / 3',
        r: -8,
        o: 0.94,
        dx: 12,
        dy: 9,
        spin: 2,
        dur: 23,
        delay: -12,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-eliquidshop',
        left: 38,
        top: 90,
        w: 84,
        ar: '3 / 4',
        r: 12,
        o: 0.5,
        dx: 10,
        dy: 8,
        spin: -2,
        dur: 29,
        delay: -6,
        blur: 0.4,
        faint: true,
    },
    {
        img: 'by-product2',
        left: 62,
        top: 87,
        w: 104,
        ar: '4 / 3',
        r: 10,
        o: 0.93,
        dx: 12,
        dy: 9,
        spin: -2,
        dur: 25,
        delay: -15,
        blur: 0,
        keep: true,
    },
    {
        img: 'by-monkey',
        left: 71,
        top: 81,
        w: 90,
        ar: '3 / 4',
        r: -12,
        o: 0.42,
        dx: 10,
        dy: 8,
        spin: 2,
        dur: 27,
        delay: -4,
        blur: 0.5,
        faint: true,
    },
];

function tileStyle(tile: HeroTile): TileStyle {
    return {
        left: `${tile.left}%`,
        top: `${tile.top}%`,
        '--w': `${tile.w}px`,
        '--ar': tile.ar,
        '--r': `${tile.r}deg`,
        '--o': tile.o,
        '--dx': `${tile.dx}px`,
        '--dy': `${tile.dy}px`,
        '--spin': `${tile.spin}deg`,
        '--dur': `${tile.dur}s`,
        '--delay': `${tile.delay}s`,
        '--blur': `${tile.blur}px`,
    };
}

const tickerItems = [
    { label: 'Devices', text: 'pods, pens, mods' },
    { label: 'E-liquids', text: 'fruit, menthol, tobacco' },
    { label: 'Coils', text: 'the good ones' },
    { label: 'Accessories', text: 'cases, chargers, tools' },
    { label: 'Help', text: 'a real person, not a chatbot' },
];

const lanes = [
    {
        index: '01',
        title: 'Devices',
        copy: 'Pods and pens that fit a pocket and a routine.',
        image: '/images/storefront/by-rda.jpg',
        imageAlt: 'Rebuildable atomizer close-up',
    },
    {
        index: '02',
        title: 'E-liquids',
        copy: 'Fruit, menthol, tobacco — a tight, tested edit.',
        image: '/images/storefront/by-monkey.jpg',
        imageAlt: 'A row of e-liquid bottles',
    },
    {
        index: '03',
        title: 'Starter kits',
        copy: 'Everything for the first week, in one box.',
        image: '/images/storefront/cc0-3.jpg',
        imageAlt: 'Starter kit case with vape gear',
    },
];

const shelfPreview: FeaturedProduct[] = [
    {
        tag: 'E-liquid',
        name: 'Fruit & menthol',
        price: 'Soon',
        subtitle: 'Nic salts · first drop',
        image: '/images/storefront/by-eliquidshop.jpg',
        imageAlt: 'Wall of e-liquid bottles',
    },
    {
        tag: 'Device',
        name: 'Pods & pens',
        price: 'Soon',
        subtitle: 'Refillable · USB-C',
        image: '/images/storefront/cc0-5.jpg',
        imageAlt: 'Slim vape pens and bottles',
    },
    {
        tag: 'Starter kit',
        name: 'Week-one kits',
        price: 'Soon',
        subtitle: 'Device · pods · charger',
        image: '/images/storefront/by-product1.jpg',
        imageAlt: 'Hand holding a vape',
    },
    {
        tag: 'Accessory',
        name: 'Coils & cases',
        price: 'Soon',
        subtitle: 'The good bits',
        image: '/images/storefront/by-rda.jpg',
        imageAlt: 'Rebuildable atomizer close-up',
    },
];

const STATIC_IMAGE_SIZES: Record<string, [number, number]> = {
    '/images/storefront/by-eliquidshop.jpg': [1024, 683],
    '/images/storefront/by-equipment.jpg': [1024, 768],
    '/images/storefront/by-monkey.jpg': [1024, 683],
    '/images/storefront/by-product1.jpg': [1024, 683],
    '/images/storefront/by-product2.jpg': [1024, 683],
    '/images/storefront/by-product3.jpg': [1024, 683],
    '/images/storefront/by-product5.jpg': [1024, 683],
    '/images/storefront/by-rda.jpg': [1024, 683],
    '/images/storefront/by-woman1.jpg': [1024, 683],
    '/images/storefront/by-woman2.jpg': [1024, 683],
    '/images/storefront/by-woman3.jpg': [1024, 683],
    '/images/storefront/by-zippo1.jpg': [683, 1024],
    '/images/storefront/by-zippo2.jpg': [683, 1024],
    '/images/storefront/cc0-3.jpg': [1024, 683],
    '/images/storefront/cc0-4.jpg': [1024, 683],
    '/images/storefront/cc0-5.jpg': [1024, 683],
    '/images/storefront/cc0-6.jpg': [1024, 1024],
    '/images/storefront/pdm-1.jpg': [1024, 728],
};

function staticImageDimensions(src?: string | null): {
    width?: number;
    height?: number;
} {
    if (!src) {
        return {};
    }

    const size = STATIC_IMAGE_SIZES[src];

    return size ? { width: size[0], height: size[1] } : {};
}

const DEFAULT_HERO_TITLE = 'Find your next everyday vape.';
const DEFAULT_HERO_IMAGE = '/images/storefront/by-woman1.jpg';

function HomeLink({
    href,
    className,
    children,
}: {
    href: string;
    className?: string;
    children: ReactNode;
}) {
    if (/^(https?:|mailto:|tel:)/i.test(href) || href.includes('#')) {
        return (
            <a href={href} className={className}>
                {children}
            </a>
        );
    }

    return (
        <Link href={href} className={className}>
            {children}
        </Link>
    );
}

function withArrow(label: string): string {
    return label.includes('→') ? label : `${label} →`;
}

export default function Home({
    brand,
    featured = [],
    sections = [],
    seo,
    preview,
}: HomeProps) {
    const { storefront } = usePage<SharedPageProps>().props;
    const contact = storefront.contact;
    const visitLine = `${contact.location} · ${contact.hours.replace(' · ', ' ')}`;

    const contactItems: Array<{ label: string; value: string; href?: string }> =
        [
            ...(contact.whatsapp
                ? [
                      {
                          label: 'WhatsApp',
                          value: contact.whatsapp,
                          href: `https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`,
                      },
                  ]
                : []),
            {
                label: 'Email',
                value: contact.email,
                href: `mailto:${contact.email}`,
            },
            { label: 'Visit', value: contact.location },
            { label: 'Hours', value: contact.hours },
        ];

    const hasHero = sections.some((section) => section.type === 'hero');
    const featuredTrackRef = useRef<HTMLDivElement>(null);

    const scrollFeatured = (direction: -1 | 1) => {
        const track = featuredTrackRef.current;

        if (!track) {
            return;
        }

        const card = track.querySelector<HTMLElement>('.vc-product');
        const amount = card ? card.offsetWidth + 18 : track.clientWidth * 0.8;

        track.scrollBy({ left: direction * amount, behavior: 'smooth' });
    };

    const renderHero = (section: HomeSection) => {
        const heroTitle = section.title || DEFAULT_HERO_TITLE;
        const ctaLabel = section.cta_label || 'Shop now';
        const ctaHref = section.cta_href || '#shop';
        const secondaryLabel = section.secondary_label || 'Our story';
        const secondaryHref = section.secondary_href || '#about';
        const note = section.note ?? 'Guest checkout · No account needed';
        const customImage =
            section.image && section.image !== DEFAULT_HERO_IMAGE
                ? section.image
                : null;

        return (
            <section key={section.id} className="vc-hero" id="top">
                <div className="vc-orbit vc-orbit-1" aria-hidden="true" />
                <div className="vc-orbit vc-orbit-2" aria-hidden="true" />

                {customImage ? (
                    <div className="vc-hero-media">
                        <ContentImage
                            src={customImage}
                            webp={section.image_webp}
                            srcSet={section.image_srcset}
                            webpSrcSet={section.image_webp_srcset}
                            width={
                                section.image_width ??
                                staticImageDimensions(customImage).width
                            }
                            height={
                                section.image_height ??
                                staticImageDimensions(customImage).height
                            }
                            alt={section.image_alt ?? section.title ?? ''}
                            sizes="(max-width: 900px) 100vw, 55vw"
                            priority
                        />
                    </div>
                ) : (
                    <div className="vc-tiles" aria-hidden="true">
                        {heroTiles.map((tile, index) => (
                            <div
                                key={`${tile.img}-${index}`}
                                className={[
                                    'vc-tile',
                                    tile.keep && 'vc-keep',
                                    tile.faint && 'vc-faint',
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                                style={tileStyle(tile)}
                            >
                                <div className="vc-drift">
                                    <ContentImage
                                        src={`/images/storefront/${tile.img}.jpg`}
                                        {...staticImageDimensions(
                                            `/images/storefront/${tile.img}.jpg`,
                                        )}
                                        alt=""
                                        sizes="160px"
                                        priority={!tile.faint}
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                <div className="vc-hero-content">
                    <span className="vc-mono vc-eyebrow">
                        {section.subtitle ?? 'Nairobi · Adults 18+'}
                    </span>
                    <h1>
                        {heroTitle === DEFAULT_HERO_TITLE ? (
                            <>
                                Find your next
                                <br />
                                <em>everyday vape.</em>
                            </>
                        ) : (
                            heroTitle
                        )}
                    </h1>
                    {section.body && <p className="vc-sub">{section.body}</p>}
                    <div className="vc-hero-cta">
                        <HomeLink className="vc-pill" href={ctaHref}>
                            {ctaLabel}
                        </HomeLink>
                        <HomeLink className="vc-ghost" href={secondaryHref}>
                            {withArrow(secondaryLabel)}
                        </HomeLink>
                    </div>
                    {note && (
                        <span className="vc-mono vc-hero-note">{note}</span>
                    )}
                </div>

                <a
                    className="vc-scroll-cue"
                    href="#features"
                    aria-label="Scroll to explore the shelf"
                >
                    <svg
                        width="14"
                        height="14"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="2"
                        aria-hidden="true"
                    >
                        <path d="M6 9l6 6 6-6" />
                    </svg>
                </a>

                <aside className="vc-visit-card">
                    <i aria-hidden="true" />
                    <div>
                        <b>Visit the shelf</b>
                        <span>{visitLine}</span>
                    </div>
                </aside>
            </section>
        );
    };

    const renderTrustStrip = (section: HomeSection) => {
        const items =
            section.items.length > 0
                ? section.items.map((item) => ({
                      label: item.title ?? '',
                      text: item.subtitle ?? '',
                  }))
                : tickerItems;

        return (
            <div key={section.id} className="vc-wrap">
                <div
                    className="vc-ticker"
                    role="region"
                    aria-label={section.title ?? 'Store highlights'}
                >
                    {items.map((item, index) => (
                        <span key={`${item.label}-${index}`}>
                            <b>{item.label}</b>
                            {item.text ? ` — ${item.text}` : ''}
                        </span>
                    ))}
                </div>
            </div>
        );
    };

    const renderFeaturedCategories = (section: HomeSection, index: number) => {
        const firstCategories =
            sections.findIndex(
                (candidate) => candidate.type === 'featured_categories',
            ) === index;
        const items =
            section.items.length > 0
                ? section.items.map((item) => ({
                      title: item.title ?? 'Browse',
                      copy: item.subtitle ?? '',
                      image: item.image ?? '/images/storefront/by-rda.jpg',
                      image_webp: item.image_webp,
                      image_srcset: item.image_srcset,
                      image_webp_srcset: item.image_webp_srcset,
                      image_width: item.image_width,
                      image_height: item.image_height,
                      imageAlt: item.image_alt ?? item.title ?? '',
                      href: item.href ?? '/shop',
                  }))
                : lanes.map((lane) => ({
                      title: lane.title,
                      copy: lane.copy,
                      image: lane.image,
                      image_webp: null,
                      image_srcset: null,
                      image_webp_srcset: null,
                      image_width: undefined,
                      image_height: undefined,
                      ...staticImageDimensions(lane.image),
                      imageAlt: lane.imageAlt,
                      href: '/shop',
                  }));

        return (
            <section
                key={section.id}
                className="vc-features vc-wrap vc-anchor"
                id={firstCategories ? 'features' : undefined}
            >
                {(section.title || section.subtitle) && (
                    <div className="vc-section-head">
                        {section.title && <h2>{section.title}</h2>}
                        {section.subtitle && <p>{section.subtitle}</p>}
                    </div>
                )}
                <div className="vc-feature-row">
                    {items.map((item, itemIndex) => (
                        <HomeLink
                            key={`${item.title}-${itemIndex}`}
                            href={item.href}
                            className="vc-fc"
                        >
                            <div className="vc-ph">
                                <ContentImage
                                    src={item.image}
                                    webp={item.image_webp}
                                    srcSet={item.image_srcset}
                                    webpSrcSet={item.image_webp_srcset}
                                    width={
                                        item.image_width ??
                                        staticImageDimensions(item.image).width
                                    }
                                    height={
                                        item.image_height ??
                                        staticImageDimensions(item.image).height
                                    }
                                    alt={item.imageAlt}
                                    sizes="(max-width: 640px) 92vw, (max-width: 1000px) 32vw, 420px"
                                />
                            </div>
                            <div className="vc-body">
                                <div>
                                    <span className="vc-num">
                                        {String(itemIndex + 1).padStart(2, '0')}
                                    </span>
                                    <h3>{item.title}</h3>
                                    <p>{item.copy}</p>
                                </div>
                                <span className="vc-go" aria-hidden="true">
                                    →
                                </span>
                            </div>
                        </HomeLink>
                    ))}
                </div>
                {section.cta_label && section.cta_href && (
                    <div className="vc-section-cta">
                        <HomeLink className="vc-arrow" href={section.cta_href}>
                            {withArrow(section.cta_label)}
                        </HomeLink>
                    </div>
                )}
            </section>
        );
    };

    const renderFeaturedProducts = (section: HomeSection, index: number) => {
        const firstProducts =
            sections.findIndex(
                (candidate) => candidate.type === 'featured_products',
            ) === index;
        const limit = section.limit > 0 ? section.limit : 4;
        const configured = section.items.slice(0, limit).map((item) => ({
            tag: item.tag ?? 'Vape Circuit',
            name: item.title ?? 'Product',
            price: item.price ?? '',
            subtitle: item.subtitle ?? '',
            image: item.image ?? '/images/storefront/by-product1.jpg',
            image_webp: item.image_webp,
            image_srcset: item.image_srcset,
            image_webp_srcset: item.image_webp_srcset,
            image_width: item.image_width,
            image_height: item.image_height,
            imageAlt: item.image_alt ?? item.title ?? 'Product',
            href: item.href ?? '/shop',
        }));
        const products: FeaturedProduct[] =
            configured.length > 0
                ? configured
                : featured.length > 0
                  ? featured
                  : shelfPreview;
        const isPreview = configured.length === 0 && featured.length === 0;
        const ctaHref = section.cta_href ?? '/shop';
        const ctaLabel = section.cta_label ?? 'Shop more';
        const footCopy =
            section.subtitle ??
            (isPreview
                ? 'A taste of what’s coming — the first shelf lands soon.'
                : 'Fresh picks from the shelf, ready for checkout.');

        return (
            <section
                key={section.id}
                className="vc-strip vc-wrap vc-anchor"
                id={firstProducts ? 'shop' : undefined}
            >
                <div className="vc-section-head vc-section-head--carousel">
                    <div>
                        <h2>{section.title ?? 'Fresh on the shelf'}</h2>
                        <p>Featured picks — swipe or browse the shelf.</p>
                    </div>
                    <div className="vc-strip-controls">
                        <button
                            type="button"
                            className="vc-strip-arrow"
                            aria-label="Previous featured items"
                            onClick={() => scrollFeatured(-1)}
                        >
                            <ChevronLeft aria-hidden="true" className="size-4" />
                        </button>
                        <button
                            type="button"
                            className="vc-strip-arrow"
                            aria-label="Next featured items"
                            onClick={() => scrollFeatured(1)}
                        >
                            <ChevronRight aria-hidden="true" className="size-4" />
                        </button>
                        <HomeLink className="vc-arrow" href={ctaHref}>
                            {withArrow(ctaLabel)}
                        </HomeLink>
                    </div>
                </div>
                <div className="vc-strip-grid vc-strip-carousel" ref={featuredTrackRef}>
                    {products.map((product, productIndex) => {
                        const href =
                            product.href ?? (isPreview ? '/shop' : '/shop');
                        const content = (
                            <>
                                <div className="vc-ph">
                                    {product.tag && (
                                        <span className="vc-tag">
                                            {product.tag}
                                        </span>
                                    )}
                                    <ContentImage
                                        src={product.image}
                                        webp={product.image_webp}
                                        srcSet={product.image_srcset}
                                        webpSrcSet={product.image_webp_srcset}
                                        width={
                                            product.image_width ??
                                            staticImageDimensions(product.image)
                                                .width
                                        }
                                        height={
                                            product.image_height ??
                                            staticImageDimensions(product.image)
                                                .height
                                        }
                                        alt={product.imageAlt ?? product.name}
                                        sizes="(max-width: 640px) 92vw, (max-width: 1000px) 45vw, 300px"
                                    />
                                </div>
                                <div className="vc-body">
                                    <div className="vc-row">
                                        <h3>{product.name}</h3>
                                        {product.price && (
                                            <span className="vc-price">
                                                {product.price}
                                            </span>
                                        )}
                                    </div>
                                    {product.subtitle && (
                                        <div className="vc-sub">
                                            {product.subtitle}
                                        </div>
                                    )}
                                </div>
                            </>
                        );

                        return (
                            <HomeLink
                                key={`${product.name}-${productIndex}`}
                                href={href}
                                className="vc-product"
                            >
                                {content}
                            </HomeLink>
                        );
                    })}
                </div>
                <div className="vc-strip-foot">
                    <span className="vc-mono">{footCopy}</span>
                    <HomeLink className="vc-arrow" href={ctaHref}>
                        {withArrow(ctaLabel)}
                    </HomeLink>
                </div>
            </section>
        );
    };

    const renderPromotion = (section: HomeSection, index: number) => {
        const firstPromotion =
            sections.findIndex(
                (candidate) => candidate.type === 'promotion',
            ) === index;
        const image = section.image ?? DEFAULT_HERO_IMAGE;
        const imageAlt =
            section.image_alt ?? 'A customer enjoying a vape outdoors';

        return (
            <section
                key={section.id}
                className="vc-about vc-anchor"
                id={firstPromotion ? 'about' : undefined}
            >
                <div className="vc-wrap vc-about-grid">
                    <div className="vc-about-img">
                        <ContentImage
                            src={image}
                            webp={section.image ? section.image_webp : null}
                            srcSet={section.image ? section.image_srcset : null}
                            webpSrcSet={
                                section.image ? section.image_webp_srcset : null
                            }
                            width={
                                section.image
                                    ? (section.image_width ?? undefined)
                                    : staticImageDimensions(image).width
                            }
                            height={
                                section.image
                                    ? (section.image_height ?? undefined)
                                    : staticImageDimensions(image).height
                            }
                            alt={imageAlt}
                            sizes="(max-width: 900px) 100vw, 50vw"
                        />
                    </div>
                    <div>
                        {section.subtitle && (
                            <span className="vc-mono">{section.subtitle}</span>
                        )}
                        {section.title && <h2>{section.title}</h2>}
                        {section.body_html && (
                            <div
                                className="vc-prose vc-about-prose"
                                dangerouslySetInnerHTML={{
                                    __html: section.body_html,
                                }}
                            />
                        )}

                        {section.cta_label && section.cta_href && (
                            <div className="vc-section-cta">
                                <HomeLink
                                    className="vc-arrow"
                                    href={section.cta_href}
                                >
                                    {withArrow(section.cta_label)}
                                </HomeLink>
                            </div>
                        )}

                        <div
                            className="vc-about-contacts vc-anchor"
                            id={firstPromotion ? 'contact' : undefined}
                        >
                            {contactItems.map((item) => (
                                <div key={item.label}>
                                    <span className="vc-mono">
                                        {item.label}
                                    </span>
                                    {item.href ? (
                                        <a className="vc-val" href={item.href}>
                                            {item.value}
                                        </a>
                                    ) : (
                                        <span className="vc-val">
                                            {item.value}
                                        </span>
                                    )}
                                </div>
                            ))}
                        </div>

                        {section.highlight && (
                            <div className="vc-guest">
                                <i aria-hidden="true" />
                                <span>{section.highlight}</span>
                            </div>
                        )}
                    </div>
                </div>
            </section>
        );
    };

    const renderRichText = (section: HomeSection) => (
        <section key={section.id} className="vc-rich vc-wrap vc-anchor">
            {(section.title || section.subtitle) && (
                <div className="vc-section-head">
                    {section.title && <h2>{section.title}</h2>}
                    {section.subtitle && <p>{section.subtitle}</p>}
                </div>
            )}
            {section.body_html && (
                <div
                    className="vc-prose vc-rich-body"
                    dangerouslySetInnerHTML={{ __html: section.body_html }}
                />
            )}
            {section.image && (
                <div className="vc-rich-media">
                    <ContentImage
                        src={section.image}
                        webp={section.image_webp}
                        srcSet={section.image_srcset}
                        webpSrcSet={section.image_webp_srcset}
                        width={
                            section.image_width ??
                            staticImageDimensions(section.image).width
                        }
                        height={
                            section.image_height ??
                            staticImageDimensions(section.image).height
                        }
                        alt={section.image_alt ?? section.title ?? ''}
                        sizes="(max-width: 900px) 100vw, 760px"
                    />
                </div>
            )}
            {section.cta_label && section.cta_href && (
                <div className="vc-section-cta">
                    <HomeLink className="vc-arrow" href={section.cta_href}>
                        {withArrow(section.cta_label)}
                    </HomeLink>
                </div>
            )}
        </section>
    );

    const renderSection = (section: HomeSection, index: number) => {
        switch (section.type) {
            case 'hero':
                return renderHero(section);
            case 'trust_strip':
                return renderTrustStrip(section);
            case 'featured_categories':
                return renderFeaturedCategories(section, index);
            case 'featured_products':
                return renderFeaturedProducts(section, index);
            case 'promotion':
                return renderPromotion(section, index);
            case 'rich_text':
                return renderRichText(section);
            default:
                return null;
        }
    };

    const seoHead = seo ? (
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
    ) : (
        <SeoHead
            title="Find your next everyday vape"
            description="Less noise, more flavour. A short, considered shelf of devices and e-liquids in Nairobi — with guest checkout, no account needed."
        />
    );

    return (
        <StorefrontLayout overlayHeader={hasHero}>
            {seoHead}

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
                                Open live homepage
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

            <div className="vc-surface">
                {sections.length === 0 ? (
                    <section className="vc-rich vc-wrap" id="top">
                        <div className="vc-section-head">
                            <h2>{brand.name}</h2>
                            <p>{brand.tagline}</p>
                        </div>
                        <div className="vc-section-cta">
                            <Link className="vc-pill" href="/shop">
                                Browse the shop
                            </Link>
                        </div>
                    </section>
                ) : (
                    sections.map((section, index) =>
                        renderSection(section, index),
                    )
                )}
            </div>
        </StorefrontLayout>
    );
}
