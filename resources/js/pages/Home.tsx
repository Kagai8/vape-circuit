import { SeoHead } from '@/components/seo-head';
import StorefrontLayout from '@/layouts/storefront-layout';
import type { SharedPageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import type { CSSProperties } from 'react';

interface HomeProps {
    brand: {
        name: string;
        tagline: string;
    };
    featured?: FeaturedProduct[];
}

interface FeaturedProduct {
    name: string;
    tag: string;
    price: string;
    subtitle: string;
    image: string;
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

const shelfLines = [
    { name: 'Devices', tag: 'Pods · pens · mods' },
    { name: 'E-liquids', tag: 'Fruit · menthol · tobacco' },
    { name: 'Starter kits', tag: 'Week one, sorted' },
    { name: 'Pods & coils', tag: 'The good ones' },
    { name: 'Accessories', tag: 'Cases · chargers · tools' },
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

export default function Home({ brand, featured = [] }: HomeProps) {
    const { storefront } = usePage<SharedPageProps>().props;
    const contact = storefront.contact;
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    const isPreview = featured.length === 0;
    const products = isPreview ? shelfPreview : featured;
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

    const jsonLd = [
        {
            '@context': 'https://schema.org',
            '@type': 'Organization',
            name: brand.name,
            url: origin,
            logo: `${origin}/icon-512.png`,
        },
        {
            '@context': 'https://schema.org',
            '@type': 'WebSite',
            name: brand.name,
            url: origin,
            description: brand.tagline,
        },
    ];

    return (
        <StorefrontLayout overlayHeader>
            <SeoHead
                title="Find your next everyday vape"
                description="Less noise, more flavour. A short, considered shelf of devices and e-liquids in Nairobi — with guest checkout, no account needed."
                jsonLd={jsonLd}
            />

            <div className="vc-surface">
                <section className="vc-hero" id="top">
                    <div className="vc-orbit vc-orbit-1" aria-hidden="true" />
                    <div className="vc-orbit vc-orbit-2" aria-hidden="true" />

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
                                    <img
                                        src={`/images/storefront/${tile.img}.jpg`}
                                        alt=""
                                        loading={tile.faint ? 'lazy' : 'eager'}
                                        decoding="async"
                                        draggable={false}
                                    />
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="vc-hero-content">
                        <span className="vc-mono vc-eyebrow">
                            Nairobi · Adults 18+
                        </span>
                        <h1>
                            Find your next
                            <br />
                            <em>everyday vape.</em>
                        </h1>
                        <p className="vc-sub">
                            Less noise. More flavour. A short shelf of devices
                            and e-liquids we actually rate — no account needed.
                        </p>
                        <div className="vc-hero-cta">
                            <a className="vc-pill" href="#shop">
                                Shop now
                            </a>
                            <a className="vc-ghost" href="#about">
                                Our story →
                            </a>
                        </div>
                        <span className="vc-mono vc-hero-note">
                            Guest checkout · No account needed
                        </span>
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

                <div className="vc-wrap">
                    <div className="vc-ticker">
                        {tickerItems.map((item) => (
                            <span key={item.label}>
                                <b>{item.label}</b> — {item.text}
                            </span>
                        ))}
                    </div>
                </div>

                <section
                    className="vc-features vc-wrap vc-anchor"
                    id="features"
                >
                    <div className="vc-section-head">
                        <h2>Start where you are.</h2>
                        <p>
                            New to it, or just tired of guessing? Pick a lane —
                            we’ll keep the choices clear.
                        </p>
                    </div>
                    <div className="vc-feature-row">
                        {lanes.map((lane) => (
                            <Link
                                key={lane.title}
                                href="/shop"
                                className="vc-fc"
                            >
                                <div className="vc-ph">
                                    <img
                                        src={lane.image}
                                        alt={lane.imageAlt}
                                        loading="lazy"
                                        decoding="async"
                                    />
                                </div>
                                <div className="vc-body">
                                    <div>
                                        <span className="vc-num">
                                            {lane.index}
                                        </span>
                                        <h3>{lane.title}</h3>
                                        <p>{lane.copy}</p>
                                    </div>
                                    <span className="vc-go" aria-hidden="true">
                                        →
                                    </span>
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>

                <section className="vc-brands vc-wrap">
                    <span className="vc-mono">What we keep on the shelf</span>
                    <div className="vc-giant-list">
                        {shelfLines.map((line, index) => (
                            <div key={line.name} className="vc-giant-line">
                                <span className="vc-giant-n">0{index + 1}</span>
                                <span className="vc-giant-name">
                                    {line.name}
                                </span>
                                <span className="vc-giant-tag">{line.tag}</span>
                            </div>
                        ))}
                    </div>
                    <p className="vc-footnote">
                        A short shelf, on purpose — we only list what we’d
                        recommend ourselves.
                    </p>
                </section>

                <section className="vc-strip vc-wrap vc-anchor" id="shop">
                    <div className="vc-section-head">
                        <h2>Fresh on the shelf</h2>
                        <Link className="vc-arrow" href="/shop">
                            Shop more →
                        </Link>
                    </div>
                    <div className="vc-strip-grid">
                        {products.map((product) => {
                            const href =
                                product.href ?? (isPreview ? '/shop' : null);
                            const content = (
                                <>
                                    <div className="vc-ph">
                                        <span className="vc-tag">
                                            {product.tag}
                                        </span>
                                        <img
                                            src={product.image}
                                            alt={
                                                product.imageAlt ?? product.name
                                            }
                                            loading="lazy"
                                            decoding="async"
                                        />
                                    </div>
                                    <div className="vc-body">
                                        <div className="vc-row">
                                            <h3>{product.name}</h3>
                                            <span className="vc-price">
                                                {product.price}
                                            </span>
                                        </div>
                                        <div className="vc-sub">
                                            {product.subtitle}
                                        </div>
                                    </div>
                                </>
                            );

                            return href ? (
                                <Link
                                    key={product.name}
                                    href={href}
                                    className="vc-product"
                                >
                                    {content}
                                </Link>
                            ) : (
                                <article
                                    key={product.name}
                                    className="vc-product"
                                >
                                    {content}
                                </article>
                            );
                        })}
                    </div>
                    <div className="vc-strip-foot">
                        <span className="vc-mono">
                            A taste of what’s coming — the first shelf lands
                            soon.
                        </span>
                        <Link className="vc-arrow" href="/shop">
                            Shop more →
                        </Link>
                    </div>
                </section>

                <section className="vc-about vc-anchor" id="about">
                    <div className="vc-wrap vc-about-grid">
                        <div className="vc-about-img">
                            <img
                                src="/images/storefront/by-woman1.jpg"
                                alt="A customer enjoying a vape outdoors"
                                loading="lazy"
                                decoding="async"
                            />
                        </div>
                        <div>
                            <span className="vc-mono">The shop</span>
                            <h2>
                                A Nairobi shop,
                                <br />
                                not a mega-store.
                            </h2>
                            <p>
                                We opened Vape Circuit to make the choice
                                simpler: fewer products, better answers, no
                                pressure. Drop by the shelf in{' '}
                                {contact.location}, or message us and we’ll
                                point you to the right thing.
                            </p>

                            <div
                                className="vc-about-contacts vc-anchor"
                                id="contact"
                            >
                                {contactItems.map((item) => (
                                    <div key={item.label}>
                                        <span className="vc-mono">
                                            {item.label}
                                        </span>
                                        {item.href ? (
                                            <a
                                                className="vc-val"
                                                href={item.href}
                                            >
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

                            <div className="vc-guest">
                                <i aria-hidden="true" />
                                <span>
                                    <strong>Guest checkout, always.</strong> No
                                    account needed to order.
                                </span>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </StorefrontLayout>
    );
}
