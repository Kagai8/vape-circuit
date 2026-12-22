import { SeoHead } from '@/components/seo-head';
import { Badge } from '@/components/ui/badge';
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
} from 'lucide-react';
import type { ReactNode } from 'react';

type AccountSection = 'overview' | 'security';

interface AccountLayoutProps {
    title: string;
    description?: string;
    active?: AccountSection;
    children: ReactNode;
}

const upcomingItems = [
    { label: 'Orders', icon: PackageSearch },
    { label: 'Addresses', icon: MapPin },
];

export default function AccountLayout({
    title,
    description,
    active = 'overview',
    children,
}: AccountLayoutProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const user = auth?.user ?? null;

    const navLinkClass = (isActive: boolean) =>
        [
            'flex items-center gap-2.5 rounded-xl px-3.5 py-2.5 text-sm font-semibold transition-colors',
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

                <div className="mt-8 grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-8">
                    <aside>
                        <nav
                            aria-label="Account sections"
                            className="flex gap-1.5 overflow-x-auto rounded-2xl border border-line bg-surface p-2 shadow-card lg:flex-col"
                        >
                            <Link
                                href="/account"
                                aria-current={
                                    active === 'overview' ? 'page' : undefined
                                }
                                className={navLinkClass(active === 'overview')}
                            >
                                <LayoutDashboard
                                    aria-hidden="true"
                                    className="size-4 shrink-0"
                                />
                                Overview
                            </Link>
                            <a
                                href="/account#security"
                                className={navLinkClass(active === 'security')}
                            >
                                <Fingerprint
                                    aria-hidden="true"
                                    className="size-4 shrink-0"
                                />
                                Security
                            </a>
                            {upcomingItems.map((item) => (
                                <span
                                    key={item.label}
                                    className="flex shrink-0 items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium text-muted/80"
                                >
                                    <span className="inline-flex items-center gap-2.5">
                                        <item.icon
                                            aria-hidden="true"
                                            className="size-4 shrink-0"
                                        />
                                        {item.label}
                                    </span>
                                    <Badge
                                        variant="soft"
                                        className="text-[10px]"
                                    >
                                        Soon
                                    </Badge>
                                </span>
                            ))}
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
