import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AdminLayout from '@/layouts/admin-layout';
import type { SharedPageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowUpRight,
    CheckCircle2,
    ClipboardList,
    Fingerprint,
    History,
    MessageSquareText,
    Package,
    PenLine,
    Plus,
    ReceiptText,
    RefreshCw,
    Send,
    Settings,
    ShieldCheck,
    UserCog,
    Users,
    Wrench,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface HealthItem {
    key: string;
    label: string;
    status: 'ok' | 'warn' | 'fail' | string;
    detail: string;
    action: { url: string; label: string };
    test: string | null;
}

interface AdminIndexProps {
    access: {
        roles: string[];
        permissions: string[];
    };
    health: {
        summary: { ok: number; warn: number; fail: number; ready: boolean };
        items: HealthItem[];
    };
    test_email_url: string;
    inventory: {
        low_count: number;
        out_count: number;
        bulk_url: string;
        variants: Array<{
            id: number;
            sku: string;
            product_name: string;
            variant_name: string | null;
            stock: number;
            reserved: number;
            threshold: number;
            is_out: boolean;
            edit_url: string | null;
        }>;
    };
    links: {
        customers: string;
        orders_queue: string;
        manual_order: string;
        operations: string;
        activity: string;
        link_checker: string;
    };
}

const modules: Array<{
    title: string;
    copy: string;
    icon: typeof Package;
    href: string;
    permission?: string;
}> = [
    {
        title: 'Catalogue & stock',
        copy: 'Products, variants, low-stock thresholds, bulk price/stock edits and CSV import.',
        icon: Package,
        href: '/admin/products',
        permission: 'products.view',
    },
    {
        title: 'Orders & fulfilment',
        copy: 'Queue tabs, bulk updates, packing slips, manual payments and per-order communication logs.',
        icon: ReceiptText,
        href: '/admin/orders',
        permission: 'orders.view',
    },
    {
        title: 'Customers',
        copy: 'Customer contact details, lifetime value, order history, notes and quick manual orders.',
        icon: Users,
        href: '/admin/customers',
        permission: 'customers.view',
    },
    {
        title: 'Content & SEO',
        copy: 'Pages, homepage sections, navigation, previews before publishing and broken link checks.',
        icon: PenLine,
        href: '/admin/content/pages',
        permission: 'content.manage',
    },
    {
        title: 'Enquiries',
        copy: 'Contact form messages and customer enquiries, with replies from the dashboard.',
        icon: MessageSquareText,
        href: '/admin/enquiries',
        permission: 'enquiries.view',
    },
    {
        title: 'SMS offers',
        copy: 'Order SMS, audience segments, scheduled campaigns, templates, opt-outs and cost estimates.',
        icon: Send,
        href: '/admin/sms',
        permission: 'settings.manage',
    },
    {
        title: 'Operations',
        copy: 'Failed queue jobs, backup status and the one-click restore checklist/runbook.',
        icon: Wrench,
        href: '/admin/operations',
        permission: 'settings.manage',
    },
    {
        title: 'Activity log',
        copy: 'Who changed prices, stock, orders, refunds and settings — filterable and auditable.',
        icon: History,
        href: '/admin/activity',
        permission: 'audit.view',
    },
    {
        title: 'Staff & access',
        copy: 'Create admin and staff accounts, assign roles and control module access.',
        icon: UserCog,
        href: '/admin/staff',
        permission: 'staff.manage',
    },
    {
        title: 'Store settings',
        copy: 'Contact details, delivery rates, payment provider credentials and pickup information.',
        icon: Settings,
        href: '/admin/settings',
        permission: 'settings.manage',
    },
];

function roleLabel(roles: string[]): string {
    if (roles.includes('admin')) {
        return 'Administrator';
    }

    if (roles.includes('staff')) {
        return 'Staff';
    }

    return 'Customer';
}

function statusIcon(status: string) {
    if (status === 'ok') {
        return CheckCircle2;
    }

    if (status === 'warn') {
        return AlertTriangle;
    }

    return XCircle;
}

function statusBadgeVariant(status: string): 'success' | 'warning' | 'danger' {
    if (status === 'ok') {
        return 'success';
    }

    if (status === 'warn') {
        return 'warning';
    }

    return 'danger';
}

function statusLabel(status: string): string {
    return status === 'ok'
        ? 'Ready'
        : status === 'warn'
          ? 'Needs attention'
          : 'Blocked';
}

export default function AdminIndex({
    access,
    health,
    test_email_url,
    inventory,
    links,
}: AdminIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const user = auth?.user ?? null;
    const role = roleLabel(access.roles);
    const [sending, setSending] = useState(false);

    const sendTestEmail = () => {
        router.post(
            test_email_url,
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );
    };

    const can = (permission: string) => access.permissions.includes(permission);

    return (
        <AdminLayout
            title="Overview"
            description="Setup health, stock alerts, order queues and the tools to run the store day to day."
            active="overview"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-[1.15fr_0.85fr]">
                    <Card className="relative overflow-hidden border-navy-950 bg-navy-950 text-white">
                        <div
                            aria-hidden="true"
                            className="bg-editorial-grid-dark pointer-events-none absolute inset-0 opacity-55"
                        />
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute -top-20 -right-16 size-64 rounded-full bg-electric-500/25 blur-3xl"
                        />
                        <div className="relative flex flex-col gap-5 p-5 sm:p-6">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="font-mono text-[10.5px] font-semibold tracking-[0.18em] text-electric-300 uppercase">
                                        Admin workspace
                                    </p>
                                    <h2 className="mt-2.5 font-display text-2xl leading-tight font-bold tracking-[-0.03em] text-white sm:text-3xl">
                                        Welcome, {user?.name ?? 'there'}.
                                    </h2>
                                    <p className="mt-2.5 max-w-lg text-sm leading-relaxed text-white/65">
                                        You’re signed in with the{' '}
                                        <span className="font-semibold text-white">
                                            {role}
                                        </span>{' '}
                                        role. Check setup health, work the
                                        fulfilment queue and keep stock in
                                        shape.
                                    </p>
                                </div>
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-white/10 text-electric-300 ring-1 ring-white/10">
                                    <ShieldCheck
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </span>
                            </div>

                            <div className="flex flex-wrap gap-2.5">
                                {can('orders.manage') && (
                                    <Button asChild size="sm">
                                        <Link href={links.manual_order}>
                                            <Plus aria-hidden="true" />
                                            New manual order
                                        </Link>
                                    </Button>
                                )}
                                {can('orders.view') && (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        className="border-white/20 bg-transparent text-white hover:border-white/40 hover:bg-white/10 hover:text-white focus-visible:ring-offset-navy-950"
                                    >
                                        <Link href={links.orders_queue}>
                                            Packing queue
                                        </Link>
                                    </Button>
                                )}
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    className="border-white/20 bg-transparent text-white hover:border-white/40 hover:bg-white/10 hover:text-white focus-visible:ring-offset-navy-950"
                                >
                                    <Link href="/">
                                        View storefront
                                        <ArrowUpRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-3">
                                <CardTitle>First-run setup checklist</CardTitle>
                                <Badge
                                    variant={
                                        health.summary.fail > 0
                                            ? 'danger'
                                            : health.summary.warn > 0
                                              ? 'warning'
                                              : 'success'
                                    }
                                >
                                    {health.summary.ready
                                        ? 'Ready'
                                        : 'Action needed'}
                                </Badge>
                            </div>
                            <CardDescription>
                                Mail, payments, delivery, SMS, storage and queue
                                health at a glance.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-2.5">
                            {health.items.map((item) => {
                                const Icon = statusIcon(item.status);

                                return (
                                    <div
                                        key={item.key}
                                        className="rounded-xl border border-line bg-surface-subtle/60 p-3"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div className="flex min-w-0 items-start gap-2">
                                                <Icon
                                                    aria-hidden="true"
                                                    className={[
                                                        'mt-0.5 size-4 shrink-0',
                                                        item.status === 'ok'
                                                            ? 'text-emerald-600'
                                                            : item.status ===
                                                                'warn'
                                                              ? 'text-amber-600'
                                                              : 'text-red-600',
                                                    ].join(' ')}
                                                />
                                                <div className="min-w-0">
                                                    <p className="text-sm font-semibold text-ink">
                                                        {item.label}
                                                    </p>
                                                    <p className="mt-0.5 text-xs leading-relaxed text-muted">
                                                        {item.detail}
                                                    </p>
                                                </div>
                                            </div>
                                            <Badge
                                                variant={statusBadgeVariant(
                                                    item.status,
                                                )}
                                            >
                                                {statusLabel(item.status)}
                                            </Badge>
                                        </div>
                                        <div className="mt-2.5 flex flex-wrap gap-2">
                                            {item.test === 'mail' &&
                                                can('settings.manage') && (
                                                    <Button
                                                        type="button"
                                                        size="xs"
                                                        variant="outline"
                                                        disabled={sending}
                                                        onClick={sendTestEmail}
                                                    >
                                                        <Send aria-hidden="true" />
                                                        {sending
                                                            ? 'Sending…'
                                                            : 'Send test email'}
                                                    </Button>
                                                )}
                                            {item.test === 'mail' &&
                                                can('settings.manage') && (
                                                    <p className="w-full text-xs leading-relaxed text-muted">
                                                        Check Spam or Junk for
                                                        the test email and mark
                                                        Vape Circuit as “Not
                                                        spam”.
                                                    </p>
                                                )}
                                            {item.test === 'sms' && (
                                                <Button
                                                    asChild
                                                    size="xs"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={item.action.url}
                                                    >
                                                        Send test SMS
                                                    </Link>
                                                </Button>
                                            )}
                                            {item.test !== 'mail' &&
                                                item.test !== 'sms' && (
                                                    <Button
                                                        asChild
                                                        size="xs"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={
                                                                item.action.url
                                                            }
                                                        >
                                                            {item.action.label}
                                                        </Link>
                                                    </Button>
                                                )}
                                        </div>
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid grid-cols-1 gap-4 lg:grid-cols-[0.95fr_1.05fr]">
                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <CardTitle>
                                        Low-stock & reorder alerts
                                    </CardTitle>
                                    <CardDescription>
                                        Active variants at or below their
                                        reorder threshold. Reserved stock is
                                        held by unpaid or review orders.
                                    </CardDescription>
                                </div>
                                <div className="flex flex-wrap gap-1.5">
                                    <Badge
                                        variant={
                                            inventory.out_count > 0
                                                ? 'danger'
                                                : 'soft'
                                        }
                                    >
                                        {inventory.out_count} out of stock
                                    </Badge>
                                    <Badge
                                        variant={
                                            inventory.low_count > 0
                                                ? 'warning'
                                                : 'success'
                                        }
                                    >
                                        {inventory.low_count} low
                                    </Badge>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-3">
                            {inventory.variants.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-line bg-surface-subtle/50 p-4 text-sm text-muted">
                                    All active variants are above their reorder
                                    thresholds.
                                </div>
                            ) : (
                                <ul className="grid grid-cols-1 gap-2">
                                    {inventory.variants.map((variant) => (
                                        <li
                                            key={variant.id}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line px-3 py-2.5"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-ink">
                                                    {variant.product_name}
                                                    {variant.variant_name
                                                        ? ` — ${variant.variant_name}`
                                                        : ''}
                                                </p>
                                                <p className="mt-0.5 font-mono text-[11px] text-muted">
                                                    {variant.sku} · threshold{' '}
                                                    {variant.threshold}
                                                    {variant.reserved > 0
                                                        ? ` · ${variant.reserved} reserved`
                                                        : ''}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <Badge
                                                    variant={
                                                        variant.is_out
                                                            ? 'danger'
                                                            : 'warning'
                                                    }
                                                >
                                                    {variant.is_out
                                                        ? 'Out'
                                                        : `${variant.stock} left`}
                                                </Badge>
                                                {variant.edit_url && (
                                                    <Button
                                                        asChild
                                                        size="xs"
                                                        variant="outline"
                                                    >
                                                        <Link
                                                            href={
                                                                variant.edit_url
                                                            }
                                                        >
                                                            Edit
                                                        </Link>
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {can('products.manage') && (
                                <div className="flex flex-wrap gap-2">
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={inventory.bulk_url}>
                                            <ClipboardList aria-hidden="true" />
                                            Bulk edit price & stock
                                        </Link>
                                    </Button>
                                    <Button asChild size="sm" variant="ghost">
                                        <Link href="/admin/products?stock=low">
                                            View low-stock products
                                        </Link>
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-3">
                                <div>
                                    <CardTitle>Your access</CardTitle>
                                    <CardDescription>
                                        Roles and permissions come from the
                                        database and are enforced on every admin
                                        route.
                                    </CardDescription>
                                </div>
                                <Badge variant="brand">
                                    <Fingerprint
                                        aria-hidden="true"
                                        className="size-3"
                                    />
                                    {role}
                                </Badge>
                            </div>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4">
                            <div>
                                <p className="font-mono text-[10px] font-semibold tracking-[0.16em] text-muted uppercase">
                                    Roles
                                </p>
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {access.roles.map((roleName) => (
                                        <Badge
                                            key={roleName}
                                            variant="navy"
                                            className="capitalize"
                                        >
                                            {roleName}
                                        </Badge>
                                    ))}
                                </div>
                            </div>
                            <div>
                                <p className="font-mono text-[10px] font-semibold tracking-[0.16em] text-muted uppercase">
                                    Permissions ({access.permissions.length})
                                </p>
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {access.permissions.map((permission) => (
                                        <span
                                            key={permission}
                                            className="rounded-full border border-line bg-surface-subtle px-2.5 py-1 font-mono text-[11px] text-ink-soft"
                                        >
                                            {permission}
                                        </span>
                                    ))}
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {can('settings.manage') && (
                                    <Button asChild size="xs" variant="outline">
                                        <Link href={links.operations}>
                                            <Wrench aria-hidden="true" />
                                            Operations
                                        </Link>
                                    </Button>
                                )}
                                {can('audit.view') && (
                                    <Button asChild size="xs" variant="outline">
                                        <Link href={links.activity}>
                                            <History aria-hidden="true" />
                                            Activity log
                                        </Link>
                                    </Button>
                                )}
                                {can('content.manage') && (
                                    <Button asChild size="xs" variant="outline">
                                        <Link href={links.link_checker}>
                                            <RefreshCw aria-hidden="true" />
                                            Link checker
                                        </Link>
                                    </Button>
                                )}
                                {can('customers.view') && (
                                    <Button asChild size="xs" variant="outline">
                                        <Link href={links.customers}>
                                            <Users aria-hidden="true" />
                                            Customers
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <section>
                    <div className="mb-3 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="font-display text-xl font-bold tracking-[-0.025em] text-ink">
                                Workspace modules
                            </h2>
                            <p className="mt-1 text-sm text-muted">
                                Everything you need to run the store day to day.
                            </p>
                        </div>
                        <Badge variant="soft" className="hidden sm:inline-flex">
                            <Activity aria-hidden="true" className="size-3" />
                            All modules live
                        </Badge>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {modules
                            .filter(
                                (module) =>
                                    !module.permission ||
                                    can(module.permission),
                            )
                            .map((module) => (
                                <Link
                                    key={module.title}
                                    href={module.href}
                                    className="group block h-full rounded-2xl focus-visible:ring-2 focus-visible:ring-electric-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    <Card className="h-full transition group-hover:border-electric-300 group-hover:shadow-[0_16px_40px_-24px_rgba(11,102,255,0.45)]">
                                        <CardHeader>
                                            <div className="flex items-center justify-between gap-3">
                                                <span className="flex size-10 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                                    <module.icon
                                                        aria-hidden="true"
                                                        className="size-5"
                                                    />
                                                </span>
                                                <Badge variant="success">
                                                    Live
                                                    <ArrowUpRight
                                                        aria-hidden="true"
                                                        className="size-3"
                                                    />
                                                </Badge>
                                            </div>
                                            <CardTitle className="mt-2">
                                                {module.title}
                                            </CardTitle>
                                            <CardDescription>
                                                {module.copy}
                                            </CardDescription>
                                        </CardHeader>
                                    </Card>
                                </Link>
                            ))}
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
