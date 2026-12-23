import { BrandLockup } from '@/components/brand/brand-logo';
import type { SharedPageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function Footer() {
    const { auth, storefront } = usePage<SharedPageProps>().props;
    const user = auth?.user ?? null;
    const isStaff = user?.roles.some((role) =>
        ['admin', 'staff'].includes(role),
    );
    const contact = storefront.contact;
    const footerNav = storefront.navigation?.footer ?? [];
    const socialLinks = storefront.social ?? [];
    const fallbackFooterNav = [
        { label: 'Shop', href: '/shop' },
        { label: 'About', href: '/#about' },
        { label: 'Contact Us', href: '/contact' },
    ];
    const exploreLinks = footerNav.length > 0 ? footerNav : fallbackFooterNav;
    const year = new Date().getFullYear();
    const shelfNotesHref = `mailto:${contact.email}?subject=${encodeURIComponent(
        'Shelf notes',
    )}`;
    const visitLine = `${contact.location} · ${contact.hours.replace(' · ', ' ')}`;

    return (
        <footer className="vc-surface vc-footer">
            <div className="vc-wrap">
                <div className="vc-foot-top">
                    <div>
                        <Link
                            href="/"
                            aria-label="Vape Circuit home"
                            className="inline-flex"
                        >
                            <BrandLockup
                                className="vc-foot-logo"
                                alt="Vape Circuit"
                            />
                        </Link>
                        <p className="vc-foot-blurb">
                            A short, considered shelf of vapes and e-liquids —
                            picked in Nairobi, ordered without the fuss.
                        </p>
                    </div>

                    <div className="vc-foot-links">
                        <div>
                            <span className="vc-mono">Explore</span>
                            {exploreLinks.map((link, index) =>
                                link.href.includes('#') ? (
                                    <a
                                        key={`${link.href}-${index}`}
                                        href={link.href}
                                    >
                                        {link.label}
                                    </a>
                                ) : (
                                    <Link
                                        key={`${link.href}-${index}`}
                                        href={link.href}
                                    >
                                        {link.label}
                                    </Link>
                                ),
                            )}
                            {socialLinks.length > 0 && (
                                <div className="vc-foot-social">
                                    {socialLinks.map((link) => (
                                        <a
                                            key={link.network}
                                            href={link.href}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            {link.label}
                                        </a>
                                    ))}
                                </div>
                            )}
                        </div>
                        <div>
                            <span className="vc-mono">Visit</span>
                            <Link href="/contact">{contact.location}</Link>
                            <Link href="/contact">{visitLine}</Link>
                            <Link href="/track">Track an order</Link>
                            <Link href="/sitemap">Sitemap</Link>
                        </div>
                        <div>
                            <span className="vc-mono">Manage</span>
                            <Link href="/admin">Admin console</Link>
                            <Link href="/admin/products">Catalogue CMS</Link>
                            <Link href="/admin/imports">CSV import</Link>
                        </div>
                    </div>

                    <div className="vc-news">
                        <span className="vc-mono">Shelf notes</span>
                        <p>
                            Occasional emails about new arrivals and restocks.
                            No noise.
                        </p>
                        <a className="vc-news-field" href={shelfNotesHref}>
                            <span>Email us to join</span>
                            <span aria-hidden="true">→</span>
                        </a>
                    </div>
                </div>

                <div className="vc-foot-bottom">
                    <span>© {year} Vape Circuit</span>
                    <span className="vc-age">
                        18+ only · Nicotine is addictive
                    </span>
                    <span className="vc-credits">
                        Photos: Vaping360, lindsay-fox, wstryder (CC BY 2.0);
                        SouthendCC, Dakiny (CC0); ~ToriRoderic,
                        alachuacountyinter (PDM) via Openverse
                    </span>
                </div>

                <div className="vc-foot-quiet">
                    {user ? (
                        <>
                            <Link href="/account">Your account</Link>
                            {isStaff && (
                                <>
                                    <Link href="/admin">Admin console</Link>
                                    <Link href="/admin/products">
                                        Catalogue CMS
                                    </Link>
                                </>
                            )}
                        </>
                    ) : (
                        <>
                            <Link href="/login">
                                Already have an account? Sign in
                            </Link>
                            <Link href="/admin">
                                Staff? Open the admin console
                            </Link>
                            <Link href="/admin/products">Catalogue CMS</Link>
                        </>
                    )}
                </div>
            </div>
        </footer>
    );
}
