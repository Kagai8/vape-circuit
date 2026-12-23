import { BrandLockup } from '@/components/brand/brand-logo';
import { AccountMenu } from '@/components/storefront/account-menu';
import { useCartUI } from '@/components/storefront/cart-context';
import { MobileMenu } from '@/components/storefront/mobile-menu';
import type { NavItem, SharedPageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';
import { useEffect, useState } from 'react';

function CartButton() {
    const { openCart } = useCartUI();
    const cart = usePage<SharedPageProps>().props.cart;
    const count = cart?.count ?? 0;

    return (
        <button
            type="button"
            className="vc-cart-btn"
            onClick={openCart}
            aria-label={
                count > 0
                    ? `Open cart, ${count} ${count === 1 ? 'item' : 'items'}`
                    : 'Open cart'
            }
        >
            <ShoppingBag aria-hidden="true" className="size-[18px]" />
            {count > 0 && (
                <span className="vc-cart-count" aria-hidden="true">
                    {count > 99 ? '99+' : count}
                </span>
            )}
        </button>
    );
}

export const defaultNavItems: NavItem[] = [
    { label: 'Shop', href: '/shop' },
    { label: 'About', href: '/#about' },
    { label: 'Contact Us', href: '/#contact' },
];

export function Header({
    navItems,
    overlay = false,
}: {
    navItems?: NavItem[];
    overlay?: boolean;
}) {
    const page = usePage<SharedPageProps>();
    const user = page.props.auth?.user ?? null;
    const storefront = page.props.storefront;
    const announcement = storefront?.announcement ?? null;
    const sharedNav = storefront?.navigation?.header ?? [];
    const sourceNav =
        navItems ?? (sharedNav.length > 0 ? sharedNav : defaultNavItems);
    const pathname = page.url.split('?')[0].split('#')[0];
    const isHome = pathname === '/';
    const isCatalogue =
        pathname === '/shop' ||
        pathname.startsWith('/shop/') ||
        pathname.startsWith('/products/');
    const shopNowHref = isHome ? '#shop' : isCatalogue ? '#top' : '/shop';

    const [mobileOpen, setMobileOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);

    useEffect(() => {
        if (!overlay) {
            return;
        }

        const onScroll = () => setScrolled(window.scrollY > 12);

        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });

        return () => window.removeEventListener('scroll', onScroll);
    }, [overlay]);

    const resolvedNav = sourceNav.map((item) =>
        item.label === 'Shop' ? { ...item, href: '/shop' } : item,
    );

    const navClass = overlay
        ? `vc-nav vc-nav--overlay ${scrolled ? 'vc-nav--scrolled' : 'vc-nav--top'}`
        : 'vc-nav vc-nav--static';

    return (
        <>
            <header className={`${navClass} vc-surface`}>
                {announcement && (
                    <div
                        className="vc-announcement"
                        role="region"
                        aria-label="Store announcement"
                    >
                        {announcement.href ? (
                            <a href={announcement.href}>{announcement.text}</a>
                        ) : (
                            <span>{announcement.text}</span>
                        )}
                    </div>
                )}
                <div className="vc-nav-in">
                    <button
                        type="button"
                        className="vc-menu-btn"
                        aria-label="Open menu"
                        aria-expanded={mobileOpen}
                        onClick={() => setMobileOpen(true)}
                    >
                        <span />
                        <span />
                    </button>

                    <nav aria-label="Primary" className="vc-nav-links">
                        {resolvedNav.map((item, index) =>
                            item.href.includes('#') ? (
                                <a
                                    key={`${item.href}-${index}`}
                                    href={item.href}
                                >
                                    {item.label}
                                </a>
                            ) : (
                                <Link
                                    key={`${item.href}-${index}`}
                                    href={item.href}
                                >
                                    {item.label}
                                </Link>
                            ),
                        )}
                    </nav>

                    <Link
                        href="/"
                        aria-label="Vape Circuit home"
                        className="vc-nav-logo"
                    >
                        <BrandLockup
                            className="vc-nav-logo-img"
                            alt="Vape Circuit"
                        />
                    </Link>

                    <div className="vc-nav-right">
                        {shopNowHref.startsWith('#') ? (
                            <a className="vc-pill" href={shopNowHref}>
                                Shop now
                            </a>
                        ) : (
                            <Link className="vc-pill" href={shopNowHref}>
                                Shop now
                            </Link>
                        )}
                        <CartButton />
                        {user ? (
                            <AccountMenu user={user} />
                        ) : (
                            <div className="vc-nav-auth">
                                <Link href="/login" className="vc-nav-signin">
                                    Sign in
                                </Link>
                                <Link href="/register" className="vc-pill">
                                    Sign up
                                </Link>
                            </div>
                        )}
                    </div>
                </div>
            </header>

            <MobileMenu
                open={mobileOpen}
                onOpenChange={setMobileOpen}
                navItems={resolvedNav}
                user={user}
                shopHref={shopNowHref}
            />
        </>
    );
}
