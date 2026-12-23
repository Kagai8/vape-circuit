import { BrandLockup } from '@/components/brand/brand-logo';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { AuthUser, NavItem, SharedPageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    LayoutDashboard,
    LogOut,
    ShieldCheck,
    ShoppingBag,
} from 'lucide-react';

interface MobileMenuProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    navItems: NavItem[];
    user: AuthUser | null;
    shopHref?: string;
}

export function MobileMenu({
    open,
    onOpenChange,
    navItems,
    user,
    shopHref = '/#shop',
}: MobileMenuProps) {
    const cart = usePage<SharedPageProps>().props.cart;
    const cartCount = cart?.count ?? 0;
    const isStaff = user?.roles.some((role) =>
        ['admin', 'staff'].includes(role),
    );

    const close = () => onOpenChange(false);

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent side="left" className="vc-surface gap-0 p-0">
                <SheetHeader className="flex-row items-center justify-between border-b border-[rgba(11,30,53,0.12)] p-5 pr-14">
                    <SheetTitle className="sr-only">Menu</SheetTitle>
                    <SheetDescription className="sr-only">
                        Storefront navigation and account links.
                    </SheetDescription>
                    <BrandLockup className="h-[26px]" alt="Vape Circuit" />
                </SheetHeader>

                <div className="flex flex-1 flex-col overflow-y-auto p-4">
                    <nav aria-label="Mobile primary" className="vc-mobile-nav">
                        {navItems.map((item, index) =>
                            item.href.includes('#') ? (
                                <a
                                    key={`${item.href}-${index}`}
                                    href={item.href}
                                    onClick={close}
                                >
                                    <span>{item.label}</span>
                                    <span className="vc-mobile-num">
                                        0{index + 1}
                                    </span>
                                </a>
                            ) : (
                                <Link
                                    key={`${item.href}-${index}`}
                                    href={item.href}
                                    onClick={close}
                                >
                                    <span>{item.label}</span>
                                    <span className="vc-mobile-num">
                                        0{index + 1}
                                    </span>
                                </Link>
                            ),
                        )}
                    </nav>

                    <div className="mt-auto space-y-3 border-t border-[rgba(11,30,53,0.12)] pt-6">
                        <Link
                            href="/cart"
                            onClick={close}
                            className="flex w-full items-center justify-between rounded-full border border-[rgba(11,30,53,0.16)] px-5 py-3 text-sm font-medium text-[#0B1E35] transition-colors hover:border-[#0B66FF] hover:text-[#0B66FF]"
                        >
                            <span className="inline-flex items-center gap-2">
                                <ShoppingBag
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                Cart
                                {cartCount > 0 && (
                                    <span className="vc-mobile-cart-count">
                                        {cartCount}
                                    </span>
                                )}
                            </span>
                            <ArrowUpRight
                                aria-hidden="true"
                                className="size-4"
                            />
                        </Link>
                        {user ? (
                            <>
                                <div className="vc-mobile-note">
                                    <p className="font-semibold text-[#0B1E35]">
                                        {user.name}
                                    </p>
                                    <p className="mt-0.5 truncate text-xs">
                                        {user.email}
                                    </p>
                                </div>
                                <Link
                                    href="/account"
                                    onClick={close}
                                    className="flex w-full items-center justify-between rounded-full border border-[rgba(11,30,53,0.16)] px-5 py-3 text-sm font-medium text-[#0B1E35] transition-colors hover:border-[#0B66FF] hover:text-[#0B66FF]"
                                >
                                    <span className="inline-flex items-center gap-2">
                                        <LayoutDashboard
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        Profile
                                    </span>
                                    <ArrowUpRight
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </Link>
                                {isStaff && (
                                    <Link
                                        href="/admin"
                                        onClick={close}
                                        className="flex w-full items-center justify-between rounded-full border border-[rgba(11,30,53,0.16)] px-5 py-3 text-sm font-medium text-[#0B1E35] transition-colors hover:border-[#0B66FF] hover:text-[#0B66FF]"
                                    >
                                        <span className="inline-flex items-center gap-2">
                                            <ShieldCheck
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            Admin dashboard
                                        </span>
                                        <ArrowUpRight
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                    </Link>
                                )}
                                <button
                                    type="button"
                                    className="inline-flex w-full items-center justify-center gap-2 rounded-full px-5 py-3 text-sm font-medium text-danger-600 transition-colors hover:bg-danger-50"
                                    onClick={() => {
                                        close();
                                        router.post('/logout');
                                    }}
                                >
                                    <LogOut
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    Sign out
                                </button>
                            </>
                        ) : (
                            <>
                                {shopHref.startsWith('#') ? (
                                    <a
                                        href={shopHref}
                                        onClick={close}
                                        className="vc-pill w-full justify-center"
                                    >
                                        Shop now
                                    </a>
                                ) : (
                                    <Link
                                        href={shopHref}
                                        onClick={close}
                                        className="vc-pill w-full justify-center"
                                    >
                                        Shop now
                                    </Link>
                                )}
                                <div className="vc-mobile-note text-center">
                                    <p>
                                        Already have an account?{' '}
                                        <Link
                                            href="/login"
                                            onClick={close}
                                            className="font-medium text-[#0B66FF] underline underline-offset-4"
                                        >
                                            Sign in
                                        </Link>
                                    </p>
                                    <p className="mt-2">
                                        New to Vape Circuit?{' '}
                                        <Link
                                            href="/register"
                                            onClick={close}
                                            className="font-medium text-[#0B66FF] underline underline-offset-4"
                                        >
                                            Create an account
                                        </Link>
                                    </p>
                                    <p className="mt-2">
                                        <Link
                                            href="/track"
                                            onClick={close}
                                            className="font-medium text-[#0B66FF] underline underline-offset-4"
                                        >
                                            Track an order
                                        </Link>
                                    </p>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            </SheetContent>
        </Sheet>
    );
}
