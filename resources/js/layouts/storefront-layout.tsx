import { CartDrawer } from '@/components/storefront/cart-drawer';
import { Footer } from '@/components/storefront/footer';
import { defaultNavItems, Header } from '@/components/storefront/header';
import type { NavItem } from '@/types';
import type { ReactNode } from 'react';

interface StorefrontLayoutProps {
    children: ReactNode;
    navItems?: NavItem[];
    showFooter?: boolean;
    overlayHeader?: boolean;
}

export default function StorefrontLayout({
    children,
    navItems = defaultNavItems,
    showFooter = true,
    overlayHeader = false,
}: StorefrontLayoutProps) {
    return (
        <div className="flex min-h-dvh flex-col bg-surface text-ink">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-[60] focus:rounded-full focus:bg-navy-900 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
            >
                Skip to content
            </a>
            <Header navItems={navItems} overlay={overlayHeader} />
            <main id="main-content" className="flex-1">
                {children}
            </main>
            {showFooter && <Footer />}
            <CartDrawer />
        </div>
    );
}
