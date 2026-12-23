import { SeoHead } from '@/components/seo-head';
import { Button } from '@/components/ui/button';
import StorefrontLayout from '@/layouts/storefront-layout';
import type { SharedPageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Fingerprint,
    LayoutDashboard,
    LogOut,
    MapPin,
    PackageSearch,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import type { ReactNode } from 'react';

type AccountSection =
    'overview' | 'profile' | 'orders' | 'addresses' | 'security';

interface AccountLayoutProps {
    title: string;
    description?: string;
    active?: AccountSection;
    children: ReactNode;
}

const navItems: Array<{
    key: AccountSection;
    label: string;
    href: string;
    icon: typeof LayoutDashboard;
    anchor?: boolean;
}> = [
    {
        key: 'overview',
        label: 'Overview',
        href: '/account',
        icon: LayoutDashboard,
    },
    {
        key: 'profile',
        label: 'Profile & security',
        href: '/account/profile',
        icon: UserRound,
    },
    {
        key: 'orders',
        label: 'Orders',
        href: '/account/orders',
        icon: PackageSearch,
    },
    {
        key: 'addresses',
        label: 'Addresses',
        href: '/account/addresses',
        icon: MapPin,
    },
    {
        key: 'security',
        label: 'Passkeys',
        href: '/account#security',
        icon: Fingerprint,
        anchor: true,
    },
];

export default function AccountLayout({
    title,
    description,
    active = 'overview',
    children,
}: AccountLayoutProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const user = auth?.user ?? null;
    const isStaff = (user?.roles ?? []).some((role) =>
        ['admin', 'staff'].includes(role),
    );

    const navLinkClass = (isActive: boolean) =>
        [
            'flex shrink-0 items-center gap-2.5 rounded-xl px-3.5 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors',
            isActive
                ? 'bg-electric-50 text-electric-700'
                : 'text-ink-soft hover:bg-surface-subtle hover:text-ink',
        ].join(' ');

    return (
        <StorefrontLayout>
            <SeoHead title={title} noindex />

            <div className="container-page py-10 lg:py-14">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="eyebrow">Your account</p>
                        <h1 className="mt-2.5 font-display text-3xl font-bold tracking-[-0.035em] text-ink sm:text-4xl">
                            {title}
                        </h1>
                        {description && (
                            <p className="mt-2.5 max-w-xl text-[15px] leading-relaxed text-muted">
                                {description}
                            </p>
                        )}
                    </div>
                    {user && (
                        <div className="flex items-center gap-2 text-sm text-muted">
                            <span className="hidden sm:inline">
                                Signed in as
                            </span>
                            <span className="max-w-56 truncate font-semibold text-ink">
                                {user.email}
                            </span>
                        </div>
                    )}
                </div>

                <div className="mt-8 grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-8">
                    <aside className="min-w-0">
                        <nav
                            aria-label="Account sections"
                            className="flex gap-1.5 overflow-x-auto rounded-2xl border border-line bg-surface p-2 shadow-card lg:flex-col"
                        >
                            {navItems.map((item) => {
                                const isActive = active === item.key;
                                const Icon = item.icon;
                                const className = navLinkClass(isActive);

                                return item.anchor ? (
                                    <a
                                        key={item.key}
                                        href={item.href}
                                        className={className}
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className="size-4 shrink-0"
                                        />
                                        {item.label}
                                    </a>
                                ) : (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        aria-current={
                                            isActive ? 'page' : undefined
                                        }
                                        className={className}
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className="size-4 shrink-0"
                                        />
                                        {item.label}
                                    </Link>
                                );
                            })}
                            {isStaff && (
                                <Link
                                    href="/admin"
                                    className={navLinkClass(false)}
                                >
                                    <ShieldCheck
                                        aria-hidden="true"
                                        className="size-4 shrink-0"
                                    />
                                    Admin Panel
                                </Link>
                            )}
                            <div className="hidden border-t border-line px-1 pt-2 lg:block">
                                <Button
                                    variant="ghost"
                                    className="w-full justify-start px-3.5 text-danger-600 hover:bg-danger-50 hover:text-danger-700"
                                    onClick={() => router.post('/logout')}
                                >
                                    <LogOut aria-hidden="true" />
                                    Sign out
                                </Button>
                            </div>
                        </nav>
                    </aside>

                    <div className="min-w-0">{children}</div>
                </div>
            </div>
        </StorefrontLayout>
    );
}
