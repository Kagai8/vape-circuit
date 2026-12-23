import { ConfirmDialogHost } from '@/components/admin/confirm-dialog';
import { BrandLockup } from '@/components/brand/brand-logo';
import { SeoHead } from '@/components/seo-head';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { AuthUser, SharedPageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    BarChart3,
    History,
    LayoutDashboard,
    LockKeyhole,
    LogOut,
    Megaphone,
    Menu,
    MessageSquareText,
    Package,
    Boxes,
    PenLine,
    ReceiptText,
    Settings,
    ShieldCheck,
    Users,
    Wrench,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';

export type AdminSection =
    | 'overview'
    | 'catalogue'
    | 'orders'
    | 'stock'
    | 'reports'
    | 'customers'
    | 'content'
    | 'enquiries'
    | 'sms'
    | 'operations'
    | 'activity'
    | 'staff'
    | 'settings';

const adminNav: Array<{
    key: AdminSection;
    label: string;
    icon: typeof LayoutDashboard;
    href?: string;
    permission?: string;
    soon?: boolean;
}> = [
    {
        key: 'overview',
        label: 'Overview',
        icon: LayoutDashboard,
        href: '/admin',
    },
    {
        key: 'catalogue',
        label: 'Catalogue',
        icon: Package,
        href: '/admin/products',
    },
    {
        key: 'orders',
        label: 'Orders',
        icon: ReceiptText,
        href: '/admin/orders',
        permission: 'orders.view',
    },
    {
        key: 'customers',
        label: 'Customers',
        icon: Users,
        href: '/admin/customers',
        permission: 'customers.view',
    },
    {
        key: 'reports',
        label: 'Reports',
        icon: BarChart3,
        href: '/admin/reports',
        permission: 'reports.view',
    },
    {
        key: 'content',
        label: 'Content & SEO',
        icon: PenLine,
        href: '/admin/content/pages',
        permission: 'content.manage',
    },
    {
        key: 'enquiries',
        label: 'Enquiries',
        icon: MessageSquareText,
        href: '/admin/enquiries',
        permission: 'enquiries.view',
    },
    {
        key: 'sms',
        label: 'SMS offers',
        icon: Megaphone,
        href: '/admin/sms',
        permission: 'settings.manage',
    },
    {
        key: 'operations',
        label: 'Operations',
        icon: Wrench,
        href: '/admin/operations',
        permission: 'settings.manage',
    },
    {
        key: 'activity',
        label: 'Activity log',
        icon: History,
        href: '/admin/activity',
        permission: 'audit.view',
    },
    {
        key: 'settings',
        label: 'Settings',
        icon: Settings,
        href: '/admin/settings',
        permission: 'settings.manage',
    },
    {
        key: 'staff',
        label: 'Staff',
        icon: ShieldCheck,
        href: '/admin/staff',
        permission: 'staff.manage',
    },
];

const catalogueNav: Array<{
    label: string;
    href: string;
    permission: string;
    match: (pathname: string) => boolean;
}> = [
    {
        label: 'Products',
        href: '/admin/products',
        permission: 'products.view',
        match: (pathname) =>
            pathname.startsWith('/admin/products') ||
            pathname.startsWith('/admin/variants'),
    },
    {
        label: 'Stock',
        href: '/admin/stock',
        permission: 'stock.adjust',
        match: (pathname) => pathname.startsWith('/admin/stock'),
    },
    {
        label: 'Categories',
        href: '/admin/categories',
        permission: 'categories.view',
        match: (pathname) => pathname.startsWith('/admin/categories'),
    },
    {
        label: 'Attributes',
        href: '/admin/attributes',
        permission: 'products.view',
        match: (pathname) => pathname.startsWith('/admin/attributes'),
    },
    {
        label: 'CSV import',
        href: '/admin/imports',
        permission: 'products.import',
        match: (pathname) => pathname.startsWith('/admin/imports'),
    },
];

const contentNav: Array<{
    label: string;
    href: string;
    match: (pathname: string) => boolean;
}> = [
    {
        label: 'Pages',
        href: '/admin/content/pages',
        match: (pathname) => pathname.startsWith('/admin/content/pages'),
    },
    {
        label: 'Homepage',
        href: '/admin/content/homepage',
        match: (pathname) => pathname.startsWith('/admin/content/homepage'),
    },
    {
        label: 'Navigation',
        href: '/admin/content/navigation',
        match: (pathname) => pathname.startsWith('/admin/content/navigation'),
    },
    {
        label: 'SEO & analytics',
        href: '/admin/content/seo',
        match: (pathname) => pathname.startsWith('/admin/content/seo'),
    },
    {
        label: 'Link checker',
        href: '/admin/content/links',
        match: (pathname) => pathname.startsWith('/admin/content/links'),
    },
];

function initialsOf(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function roleLabel(user: AuthUser | null): string {
    if (!user) {
        return 'Guest';
    }

    if (user.roles.includes('admin')) {
        return 'Administrator';
    }

    if (user.roles.includes('staff')) {
        return 'Staff';
    }

    return 'Customer';
}

function SidebarBody({
    active,
    user,
    onNavigate,
}: {
    active: AdminSection;
    user: AuthUser | null;
    onNavigate?: () => void;
}) {
    const pathname = usePage().url.split('?')[0].split('#')[0];
    const can = (permission: string) =>
        user?.permissions.includes(permission) ?? false;

    return (
        <div className="relative flex h-full flex-col bg-navy-950 text-white">
            <div
                aria-hidden="true"
                className="bg-editorial-grid-dark pointer-events-none absolute inset-0 opacity-50"
            />
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-electric-500/20 blur-3xl"
            />

            <div className="relative flex items-center justify-between gap-3 border-b border-white/10 px-5 py-5">
                <Link
                    href="/admin"
                    onClick={onNavigate}
                    aria-label="Vape Circuit admin"
                    className="inline-flex rounded-lg"
                >
                    <BrandLockup tone="white" className="h-7" />
                </Link>
                <Badge className="border border-white/15 bg-white/10 text-white ring-0">
                    Admin
                </Badge>
            </div>

            <nav
                aria-label="Admin"
                className="relative flex-1 overflow-y-auto px-3 py-5"
            >
                <p className="px-3 pb-2 font-mono text-[10px] font-semibold tracking-[0.18em] text-white/40 uppercase">
                    Workspace
                </p>
                <ul className="grid gap-1">
                    {adminNav
                        .filter(
                            (item) => !item.permission || can(item.permission),
                        )
                        .map((item) => {
                            const isActive = item.key === active;
                            const Icon = item.icon;

                            if (item.soon) {
                                return (
                                    <li key={item.key}>
                                        <span className="flex cursor-default items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-white/45">
                                            <span className="inline-flex items-center gap-2.5">
                                                <Icon
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                                {item.label}
                                            </span>
                                            <span className="inline-flex items-center gap-1 font-mono text-[9.5px] tracking-wider text-white/35 uppercase">
                                                <LockKeyhole
                                                    aria-hidden="true"
                                                    className="size-3"
                                                />
                                                Soon
                                            </span>
                                        </span>
                                    </li>
                                );
                            }

                            return (
                                <li key={item.key}>
                                    <Link
                                        href={item.href ?? '/admin'}
                                        onClick={onNavigate}
                                        aria-current={
                                            isActive ? 'page' : undefined
                                        }
                                        className={[
                                            'flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors',
                                            isActive
                                                ? 'bg-electric-500 text-white shadow-glow'
                                                : 'text-white/70 hover:bg-white/5 hover:text-white',
                                        ].join(' ')}
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        {item.label}
                                    </Link>
                                    {item.key === 'content' &&
                                        active === 'content' && (
                                            <ul className="mt-1 mb-2 ml-[1.15rem] grid gap-0.5 border-l border-white/12 pl-3">
                                                {contentNav.map((entry) => {
                                                    const entryActive =
                                                        entry.match(pathname);

                                                    return (
                                                        <li key={entry.href}>
                                                            <Link
                                                                href={
                                                                    entry.href
                                                                }
                                                                onClick={
                                                                    onNavigate
                                                                }
                                                                aria-current={
                                                                    entryActive
                                                                        ? 'page'
                                                                        : undefined
                                                                }
                                                                className={[
                                                                    'block rounded-lg px-3 py-1.5 text-[13px] font-medium transition-colors',
                                                                    entryActive
                                                                        ? 'bg-white/10 text-white'
                                                                        : 'text-white/55 hover:bg-white/5 hover:text-white',
                                                                ].join(' ')}
                                                            >
                                                                {entry.label}
                                                            </Link>
                                                        </li>
                                                    );
                                                })}
                                            </ul>
                                        )}
                                    {item.key === 'catalogue' &&
                                        active === 'catalogue' && (
                                            <ul className="mt-1 mb-2 ml-[1.15rem] grid gap-0.5 border-l border-white/12 pl-3">
                                                {catalogueNav
                                                    .filter((entry) =>
                                                        can(entry.permission),
                                                    )
                                                    .map((entry) => {
                                                        const entryActive =
                                                            entry.match(
                                                                pathname,
                                                            );

                                                        return (
                                                            <li
                                                                key={entry.href}
                                                            >
                                                                <Link
                                                                    href={
                                                                        entry.href
                                                                    }
                                                                    onClick={
                                                                        onNavigate
                                                                    }
                                                                    aria-current={
                                                                        entryActive
                                                                            ? 'page'
                                                                            : undefined
                                                                    }
                                                                    className={[
                                                                        'block rounded-lg px-3 py-1.5 text-[13px] font-medium transition-colors',
                                                                        entryActive
                                                                            ? 'bg-white/10 text-white'
                                                                            : 'text-white/55 hover:bg-white/5 hover:text-white',
                                                                    ].join(' ')}
                                                                >
                                                                    {
                                                                        entry.label
                                                                    }
                                                                </Link>
                                                            </li>
                                                        );
                                                    })}
                                            </ul>
                                        )}
                                </li>
                            );
                        })}
                </ul>
            </nav>

            <div className="relative border-t border-white/10 p-4">
                <div className="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 p-3">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-electric-500 text-xs font-bold text-white">
                        {initialsOf(user?.name ?? 'VC')}
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-semibold text-white">
                            {user?.name ?? 'Signed in'}
                        </p>
                        <p className="truncate text-xs text-white/50">
                            {user?.email}
                        </p>
                    </div>
                    <span className="shrink-0 rounded-full bg-white/10 px-2 py-0.5 font-mono text-[9.5px] font-semibold tracking-wider text-white/70 uppercase">
                        {roleLabel(user)}
                    </span>
                </div>

                <div className="mt-3 grid gap-1.5">
                    <Link
                        href="/"
                        onClick={onNavigate}
                        className="flex items-center justify-between rounded-xl px-3 py-2 text-[13px] font-medium text-white/65 transition-colors hover:bg-white/5 hover:text-white"
                    >
                        <span className="inline-flex items-center gap-2">
                            <ArrowUpRight
                                aria-hidden="true"
                                className="size-3.5"
                            />
                            View storefront
                        </span>
                    </Link>
                    <button
                        type="button"
                        onClick={() => {
                            onNavigate?.();
                            router.post('/logout');
                        }}
                        className="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-[13px] font-medium text-white/65 transition-colors hover:bg-white/5 hover:text-white"
                    >
                        <LogOut aria-hidden="true" className="size-3.5" />
                        Sign out
                    </button>
                </div>
            </div>
        </div>
    );
}

interface AdminLayoutProps {
    title: string;
    description?: string;
    active?: AdminSection;
    children: ReactNode;
}

export default function AdminLayout({
    title,
    description,
    active = 'overview',
    children,
}: AdminLayoutProps) {
    const { auth, flash } = usePage<SharedPageProps>().props;
    const user = auth?.user ?? null;
    const [menuOpen, setMenuOpen] = useState(false);
    const flashItems = [
        flash?.success
            ? { variant: 'success' as const, text: flash.success }
            : null,
        flash?.warning
            ? { variant: 'warning' as const, text: flash.warning }
            : null,
        flash?.error ? { variant: 'danger' as const, text: flash.error } : null,
        flash?.info ? { variant: 'info' as const, text: flash.info } : null,
    ].filter(
        (
            item,
        ): item is {
            variant: 'success' | 'warning' | 'danger' | 'info';
            text: string;
        } => item !== null,
    );

    return (
        <>
            <SeoHead title={`${title} · Admin`} noindex />

            <div className="min-h-dvh bg-surface-subtle text-ink">
                <a
                    href="#admin-content"
                    className="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-[60] focus:rounded-full focus:bg-navy-900 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
                >
                    Skip to content
                </a>

                <aside className="fixed inset-y-0 left-0 z-30 hidden w-72 lg:block">
                    <SidebarBody active={active} user={user} />
                </aside>

                <div className="lg:pl-72">
                    <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-line bg-surface/90 px-4 backdrop-blur-xl sm:px-6 lg:px-8">
                        <div className="flex min-w-0 items-center gap-3">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                className="lg:hidden"
                                aria-label="Open admin menu"
                                onClick={() => setMenuOpen(true)}
                            >
                                <Menu aria-hidden="true" className="size-5" />
                            </Button>
                            <div className="min-w-0">
                                <p className="font-mono text-[10px] font-semibold tracking-[0.16em] text-muted uppercase">
                                    Admin workspace
                                </p>
                                <p className="truncate text-sm font-semibold text-ink">
                                    {title}
                                </p>
                            </div>
                        </div>

                        <div className="flex shrink-0 items-center gap-2">
                            <Badge
                                variant="brand"
                                className="hidden sm:inline-flex"
                            >
                                {roleLabel(user)}
                            </Badge>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/">
                                    <ArrowUpRight aria-hidden="true" />
                                    <span className="hidden sm:inline">
                                        Storefront
                                    </span>
                                    <span className="sr-only sm:hidden">
                                        Storefront
                                    </span>
                                </Link>
                            </Button>
                        </div>
                    </header>

                    <main
                        id="admin-content"
                        className="px-4 py-7 sm:px-6 lg:px-8 lg:py-9"
                    >
                        <div className="mx-auto w-full max-w-6xl">
                            {flashItems.length > 0 && (
                                <div className="mb-5 grid gap-2">
                                    {flashItems.map((item) => (
                                        <Alert
                                            key={`${item.variant}-${item.text}`}
                                            variant={item.variant}
                                        >
                                            {item.text}
                                        </Alert>
                                    ))}
                                </div>
                            )}
                            <div className="mb-7">
                                <h1 className="font-display text-2xl font-bold tracking-[-0.03em] text-ink sm:text-3xl">
                                    {title}
                                </h1>
                                {description && (
                                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
                                        {description}
                                    </p>
                                )}
                            </div>
                            {children}
                        </div>
                    </main>
                </div>

                <Sheet open={menuOpen} onOpenChange={setMenuOpen}>
                    <SheetContent
                        side="left"
                        className="w-[min(19rem,86vw)] gap-0 border-white/10 bg-navy-950 p-0"
                        showCloseButton={false}
                    >
                        <SheetHeader className="sr-only">
                            <SheetTitle>Admin navigation</SheetTitle>
                            <SheetDescription>
                                Navigate the admin workspace.
                            </SheetDescription>
                        </SheetHeader>
                        <SidebarBody
                            active={active}
                            user={user}
                            onNavigate={() => setMenuOpen(false)}
                        />
                    </SheetContent>
                </Sheet>
                <ConfirmDialogHost />
            </div>
        </>
    );
}
