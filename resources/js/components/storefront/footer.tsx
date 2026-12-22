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
                            <Link href="/shop">Shop</Link>
                            <a href="/#about">About</a>
                            <a href="/#contact">Contact Us</a>
                        </div>
                        <div>
                            <span className="vc-mono">Visit</span>
                            <a href="/#contact">{contact.location}</a>
                            <a href="/#contact">{visitLine}</a>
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
